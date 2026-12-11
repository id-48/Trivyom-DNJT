<?php
declare(strict_types=1);

namespace App\Services;

use Smalot\PdfParser\Parser;

final class InvoicePdfParser
{
    /**
     * @return array{
     *   sale_no:?int,auction_date:?string,bidcard_no:?string,
     *   client_name:?string,client_email:?string,client_phone:?string,client_address:?string,
     *   settlement_amount:?string,balance_amount:?string,status:string,
     *   hibid_invoice_no:?string,
     *   lot_total:?string,buyers_premium_total:?string,charges_total:?string,
     *   receipts_total:?string,surcharge_total:?string,customer_balance:?string,
     *   lots:list<array{lot_no:int,invoice_amount:string,qty:int}>,
     *   warnings:list<string>,raw_preview:string
     * }
     */
    public function parse(string $absolutePath): array
    {
        $text = $this->normalize($this->extractText($absolutePath));
        if (!str_contains($text, 'Bidcard')) {
            throw new \RuntimeException('Could not read Bidcard from PDF.');
        }

        $lines = preg_split("/\R/u", $text) ?: [];
        $lines = array_map(static fn(string $line): string => trim($line), $lines);
        $lines = array_values(array_filter($lines, static fn(string $l): bool => $l !== ''));
        $joined = implode("\n", $lines);

        $saleNo = null;
        if (preg_match('/#(\d+)\s+High/i', $joined, $m) || preg_match('/^#(\d+)\s/m', $joined, $m)) {
            $saleNo = (int) $m[1];
        }

        $auctionDate = null;
        if (preg_match('/Auction Date:\s*(\d{1,2})\/(\d{1,2})\/(\d{4})/i', $joined, $m)) {
            $auctionDate = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[1], (int) $m[2]);
        }

        $bidcard = null;
        if (preg_match('/Bidcard\s*#:\s*(\S+)/i', $joined, $m)) {
            $bidcard = $m[1];
        }

        $settlement = $this->matchMoney($joined, 'Settlement Amount');
        $status = 'unpaid';
        $balance = null;
        if (preg_match('/Balance:\s*Paid in Full/i', $joined)) {
            $status = 'paid';
            $balance = '0.00';
        } elseif (preg_match('/Balance:\s*\$?([\d,]+\.\d{2})/i', $joined, $m)) {
            $status = 'unpaid';
            $balance = Money::normalize($m[1]);
        }

        $client = $this->parseClient($lines);
        $hibid = null;
        if (preg_match('/Invoice Number:\s*(\S+)/i', $joined, $m)) {
            $hibid = rtrim($m[1], ',');
        }

        $totals = $this->parseTotalsBlock($joined);
        $lotTotal = $totals['lot_total'];
        $premium = $totals['buyers_premium_total'];
        $charges = $totals['charges_total'];
        $receipts = $totals['receipts_total'];
        $surcharge = $totals['surcharge_total'];
        $customerBalance = $totals['customer_balance'] ?? ($status === 'paid' ? '0.00' : $balance);

        // Standalone surcharge near receipt line (paid invoices)
        if ($surcharge === null && preg_match('/\$([\d,]+\.\d{2})\s*Surcharge/i', $joined, $m)) {
            $surcharge = Money::normalize($m[1]);
        }
        if ($receipts === null && preg_match('/\(([\d,]+\.\d{2})\)\s*Global\s*Payments/i', $joined, $m)) {
            $receipts = Money::normalize($m[1]);
        }
        if ($receipts === null && preg_match('/\(([\d,]+\.\d{2})\)Global\s*Payments/i', $joined, $m)) {
            $receipts = Money::normalize($m[1]);
        }

        $lots = $this->parseLots($joined);
        $warnings = $this->validate($lots, $lotTotal, $premium, $charges, $settlement, $receipts, $surcharge, $status);

        return [
            'sale_no' => $saleNo,
            'auction_date' => $auctionDate,
            'bidcard_no' => $bidcard,
            'client_name' => $client['name'],
            'client_email' => $client['email'],
            'client_phone' => $client['phone'],
            'client_address' => $client['address'],
            'settlement_amount' => $settlement,
            'balance_amount' => $balance ?? $settlement,
            'status' => $status,
            'hibid_invoice_no' => $hibid,
            'lot_total' => $lotTotal,
            'buyers_premium_total' => $premium,
            'charges_total' => $charges,
            'receipts_total' => $receipts,
            'surcharge_total' => $surcharge,
            'customer_balance' => $customerBalance,
            'lots' => $lots,
            'warnings' => $warnings,
            'raw_preview' => mb_substr($joined, 0, 1200),
        ];
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\xc2\xa0", "\u{00A0}", "\t"], ' ', $text);
        $text = preg_replace('/[ ]{2,}/', ' ', $text) ?? $text;
        return $text;
    }

    private function extractText(string $path): string
    {
        $parser = new Parser();
        $pdf = $parser->parseFile($path);
        $text = $pdf->getText();
        if (!str_contains($this->normalize($text), 'Bidcard')) {
            $pdftotext = trim((string) shell_exec('command -v pdftotext'));
            if ($pdftotext !== '') {
                $cmd = escapeshellarg($pdftotext) . ' -layout ' . escapeshellarg($path) . ' -';
                $alt = (string) shell_exec($cmd);
                if (str_contains($this->normalize($alt), 'Bidcard')) {
                    return $alt;
                }
            }
        }
        return $text;
    }

    /** @return array{name:?string,email:?string,phone:?string,address:?string} */
    private function parseClient(array $lines): array
    {
        $start = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/Bidcard\s*#:/i', $line)) {
                $start = $i + 1;
                break;
            }
        }
        if ($start === null) {
            return ['name' => null, 'email' => null, 'phone' => null, 'address' => null];
        }

        $block = [];
        for ($i = $start, $n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            if (preg_match('/^Lot\s*#/i', $line) || preg_match('/^Page\s+\d+/i', $line)) {
                break;
            }
            $line = preg_replace('/\s+(Settlement Amount|Balance):.*$/i', '', $line) ?? $line;
            $line = trim($line);
            if ($line !== '' && !preg_match('/^Diam & Jewel/i', $line)) {
                $block[] = $line;
            }
        }

        $name = $block[0] ?? null;
        $email = null;
        $phone = null;
        $addressParts = [];
        foreach (array_slice($block, 1) as $line) {
            if ($email === null && str_contains($line, '@')) {
                $email = $line;
                continue;
            }
            if ($phone === null && preg_match('/^\+?[\d\-\s()]{7,}$/', $line)) {
                $phone = preg_replace('/\s+/', '', $line);
                continue;
            }
            $addressParts[] = $line;
        }

        return [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'address' => $addressParts === [] ? null : implode(', ', $addressParts),
        ];
    }

    /** @return list<array{lot_no:int,invoice_amount:string,qty:int}> */
    private function parseLots(string $text): array
    {
        $table = $text;
        if (preg_match('/Lot\s*#.*?(?=Lot Total:)/is', $text, $region)) {
            $table = $region[0];
        }

        /** @var list<array{lot_no:int,pos:int}> $found */
        $found = [];

        // A) Lot alone on a line, next content starts with $title
        if (preg_match_all('/(?:^|\n)\s*(\d{1,6})\s*\n\s*\$/m', $table, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $hit) {
                $found[] = ['lot_no' => (int) $hit[0], 'pos' => (int) $hit[1]];
            }
        }
        // B) Lot and $title on the same line: "26 $920, 0.33ct..."
        if (preg_match_all('/(?:^|\n)\s*(\d{1,6})\s+\$/m', $table, $m2, PREG_OFFSET_CAPTURE)) {
            foreach ($m2[1] as $hit) {
                $found[] = ['lot_no' => (int) $hit[0], 'pos' => (int) $hit[1]];
            }
        }

        // Document order, unique lot numbers (first occurrence wins)
        usort($found, static fn(array $a, array $b): int => $a['pos'] <=> $b['pos']);
        $lotNos = [];
        $seen = [];
        foreach ($found as $row) {
            $n = $row['lot_no'];
            if (isset($seen[$n])) {
                continue;
            }
            // Skip tiny numbers that are clearly not lots when near table noise (qty 1 alone etc.)
            if ($n <= 0) {
                continue;
            }
            $seen[$n] = true;
            $lotNos[] = $n;
        }

        $hammers = [];
        if (preg_match_all('/Hammer Price\s+\$?([\d,]+\.\d{2})/i', $table, $hm)) {
            foreach ($hm[1] as $amt) {
                $hammers[] = Money::normalize($amt);
            }
        }

        $lots = [];
        $count = min(count($lotNos), count($hammers));
        for ($i = 0; $i < $count; $i++) {
            $lots[] = [
                'lot_no' => $lotNos[$i],
                'invoice_amount' => $hammers[$i],
                'qty' => 1,
            ];
        }
        return $lots;
    }

    /** @return array<string, ?string> */
    private function parseTotalsBlock(string $text): array
    {
        $out = [
            'lot_total' => null,
            'buyers_premium_total' => null,
            'charges_total' => null,
            'receipts_total' => null,
            'surcharge_total' => null,
            'customer_balance' => null,
        ];

        if (preg_match('/Customer Balance:\s*\$?([\d,]+\.\d{2})/i', $text, $m)) {
            $out['customer_balance'] = Money::normalize($m[1]);
        }

        // Labels stacked, then money lines (common smalot layout). Amounts may be $x.xx or ($x.xx).
        $moneyLine = '\$?\(?\$?[\d,]+\.\d{2}\)?';
        if (preg_match('/Lot Total:\s*\nBuyers Premium Total:\s*\nCharges Total:((?:\s*\nReceipts Total:)?)((?:\s*\nSurcharge Total:)?)((?:\s*\n' . $moneyLine . ')+)/i', $text, $m)) {
            $hasReceipts = trim($m[1]) !== '';
            $hasSurcharge = trim($m[2]) !== '';
            preg_match_all('/\(?\$?([\d,]+\.\d{2})\)?/', $m[3], $amts);
            $vals = $amts[1] ?? [];
            $i = 0;
            $out['lot_total'] = isset($vals[$i]) ? Money::normalize($vals[$i++]) : null;
            $out['buyers_premium_total'] = isset($vals[$i]) ? Money::normalize($vals[$i++]) : null;
            $out['charges_total'] = isset($vals[$i]) ? Money::normalize($vals[$i++]) : null;
            if ($hasReceipts && isset($vals[$i])) {
                $out['receipts_total'] = Money::normalize($vals[$i++]);
            }
            if ($hasSurcharge && isset($vals[$i])) {
                $out['surcharge_total'] = Money::normalize($vals[$i]);
            }
            return $out;
        }

        $out['lot_total'] = $this->matchMoney($text, 'Lot Total');
        $out['buyers_premium_total'] = $this->matchMoney($text, 'Buyers Premium Total');
        $out['charges_total'] = $this->matchMoney($text, 'Charges Total');
        $out['receipts_total'] = $this->matchMoney($text, 'Receipts Total');
        $out['surcharge_total'] = $this->matchMoney($text, 'Surcharge Total');
        return $out;
    }

    private function matchMoney(string $text, string $label): ?string
    {
        $q = preg_quote($label, '/');
        if (preg_match('/' . $q . ':\s*\$?\(?([\d,]+\.\d{2})\)?/i', $text, $m)) {
            return Money::normalize($m[1]);
        }
        if (preg_match('/' . $q . ':\s*\n\s*\$?\(?([\d,]+\.\d{2})\)?/i', $text, $m)) {
            return Money::normalize($m[1]);
        }
        return null;
    }

    /**
     * @param list<array{lot_no:int,invoice_amount:string,qty:int}> $lots
     * @return list<string>
     */
    private function validate(
        array $lots,
        ?string $lotTotal,
        ?string $premium,
        ?string $charges,
        ?string $settlement,
        ?string $receipts,
        ?string $surcharge,
        string $status
    ): array {
        $warnings = [];
        if ($lots === []) {
            $warnings[] = 'No lots detected in PDF';
        }
        if ($lotTotal !== null) {
            $sum = '0.00';
            foreach ($lots as $lot) {
                $sum = Money::add($sum, $lot['invoice_amount']);
            }
            if (!Money::equals($sum, $lotTotal)) {
                $warnings[] = "SUM(hammer) {$sum} != lot_total {$lotTotal}";
            }
        }
        if ($lotTotal !== null && $premium !== null && $charges !== null && $settlement !== null) {
            $calc = Money::add($lotTotal, $premium, $charges);
            if (!Money::equals($calc, $settlement)) {
                $warnings[] = "lot+premium+charges {$calc} != settlement {$settlement}";
            }
        }
        if ($status === 'paid' && $lotTotal !== null && $premium !== null && $charges !== null && $surcharge !== null && $receipts !== null) {
            $calc = Money::add($lotTotal, $premium, $charges, $surcharge);
            if (!Money::equals($calc, $receipts)) {
                $warnings[] = "paid totals {$calc} != receipts {$receipts}";
            }
        }
        return $warnings;
    }
}
