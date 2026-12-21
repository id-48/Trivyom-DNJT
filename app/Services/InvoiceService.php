<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PDO;

final class InvoiceService
{
    /**
     * Company settlement amount starts at 0.
     * Only Buy state + user-entered Amount field sets a real company_price.
     */
    public static function defaultCompanyPrice(null|string|array $unused = null): string
    {
        return '0.00';
    }

    /**
     * @param array<string, mixed> $parsed
     * @param array<string, mixed> $clientOverrides
     * @return array{invoice_id:int,warnings:list<string>,replaced:bool}
     */
    public function save(int $auctionId, array $file, array $parsed, array $clientOverrides = []): array
    {
        UploadGuard::assertPdf($file);
        $pdo = Db::pdo();

        $auction = $pdo->prepare('SELECT * FROM auctions WHERE id = ?');
        $auction->execute([$auctionId]);
        $auctionRow = $auction->fetch(PDO::FETCH_ASSOC);
        if (!$auctionRow) {
            throw new \InvalidArgumentException('Auction not found');
        }

        $bidcard = (string) ($clientOverrides['bidcard_no'] ?? $parsed['bidcard_no'] ?? '');
        if ($bidcard === '') {
            throw new \InvalidArgumentException('Bidcard number missing');
        }

        $dup = $pdo->prepare('SELECT id, pdf_path FROM invoices WHERE auction_id = ? AND bidcard_no = ?');
        $dup->execute([$auctionId, $bidcard]);
        $existing = $dup->fetch(PDO::FETCH_ASSOC) ?: null;

        $dir = storage_path('Invoices/' . $auctionRow['auction_no']);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create invoice storage folder');
        }
        $rel = $auctionRow['auction_no'] . '/' . $bidcard . '_' . date('Ymd-His') . '_' . bin2hex(random_bytes(3)) . '.pdf';
        $abs = storage_path('Invoices/' . $rel);
        $src = (string) $file['tmp_name'];
        $moved = is_uploaded_file($src) ? @move_uploaded_file($src, $abs) : false;
        if (!$moved && !@copy($src, $abs)) {
            throw new \RuntimeException('Could not store PDF');
        }
        if (!$moved && is_file($src) && str_contains($src, sys_get_temp_dir())) {
            @unlink($src);
        }

        $warnings = $parsed['warnings'] ?? [];
        if (!empty($parsed['sale_no']) && (int) $parsed['sale_no'] !== (int) $auctionRow['auction_no']) {
            $warnings[] = 'This invoice is for sale #' . $parsed['sale_no'] . ' but you selected auction #' . $auctionRow['auction_no'];
        }

        $clientName = (string) ($clientOverrides['client_name'] ?? $parsed['client_name'] ?? 'Unknown');
        $header = [
            $clientName,
            $clientOverrides['client_email'] ?? $parsed['client_email'],
            $clientOverrides['client_phone'] ?? $parsed['client_phone'],
            $clientOverrides['client_address'] ?? $parsed['client_address'],
            $parsed['sale_no'],
            $parsed['auction_date'],
            $parsed['hibid_invoice_no'],
            Money::normalize((string) ($parsed['settlement_amount'] ?? '0')),
            Money::normalize((string) ($parsed['balance_amount'] ?? '0')),
            ($parsed['status'] ?? '') === 'paid' ? 'paid' : 'unpaid',
            Money::normalize((string) ($parsed['lot_total'] ?? '0')),
            Money::normalize((string) ($parsed['buyers_premium_total'] ?? '0')),
            Money::normalize((string) ($parsed['charges_total'] ?? '0')),
            $parsed['receipts_total'] !== null ? Money::normalize((string) $parsed['receipts_total']) : null,
            $parsed['surcharge_total'] !== null ? Money::normalize((string) $parsed['surcharge_total']) : null,
            Money::normalize((string) ($parsed['customer_balance'] ?? '0')),
            (string) $file['name'],
            $rel,
        ];

        Db::begin();
        try {
            $replaced = $existing !== null;
            if ($replaced) {
                $invoiceId = (int) $existing['id'];
                $upd = $pdo->prepare(
                    'UPDATE invoices SET
                        client_name = ?, client_email = ?, client_phone = ?, client_address = ?,
                        sale_no = ?, auction_date = ?, hibid_invoice_no = ?, settlement_amount = ?, balance_amount = ?, status = ?,
                        lot_total = ?, buyers_premium_total = ?, charges_total = ?, receipts_total = ?, surcharge_total = ?, customer_balance = ?,
                        pdf_name = ?, pdf_path = ?
                     WHERE id = ?'
                );
                $upd->execute([...$header, $invoiceId]);
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO invoices (
                        auction_id, bidcard_no, client_name, client_email, client_phone, client_address,
                        sale_no, auction_date, hibid_invoice_no, settlement_amount, balance_amount, status,
                        lot_total, buyers_premium_total, charges_total, receipts_total, surcharge_total, customer_balance,
                        pdf_name, pdf_path
                    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                );
                $ins->execute([$auctionId, $bidcard, ...$header]);
                $invoiceId = (int) $pdo->lastInsertId();
            }

            $this->syncLots($pdo, $invoiceId, $auctionId, $parsed['lots'] ?? [], $replaced);

            Db::commit();

            if ($replaced && !empty($existing['pdf_path']) && $existing['pdf_path'] !== $rel) {
                $oldPdf = storage_path('Invoices/' . $existing['pdf_path']);
                if (is_file($oldPdf)) {
                    @unlink($oldPdf);
                }
            }

            return ['invoice_id' => $invoiceId, 'warnings' => $warnings, 'replaced' => $replaced];
        } catch (\Throwable $e) {
            Db::rollBack();
            if (is_file($abs)) {
                @unlink($abs);
            }
            throw $e;
        }
    }

    /**
     * Apply lots from the uploaded PDF.
     * On replace, matching lots keep Buy amount, state, payment, notes, and company edits.
     *
     * @param list<array<string, mixed>> $lots
     */
    private function syncLots(PDO $pdo, int $invoiceId, int $auctionId, array $lots, bool $replaced): void
    {
        $lotLookup = $pdo->prepare('SELECT * FROM auction_lots WHERE auction_id = ? AND lot_no = ?');
        $itemIns = $pdo->prepare(
            'INSERT INTO invoice_items (
                invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                company_id, certificate_number, company_price, price_currency, payment_status
            ) VALUES (?,?,?,?,?,?,?,?,?,?,\'unpaid\')'
        );

        $existingByLot = [];
        if ($replaced) {
            $stmt = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id = ?');
            $stmt->execute([$invoiceId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingByLot[(int) $row['lot_no']] = $row;
            }
        }

        $itemUpd = $pdo->prepare(
            'UPDATE invoice_items SET
                auction_lot_id = ?, qty = ?, invoice_amount = ?, start_bid = ?,
                company_id = COALESCE(company_id, ?),
                certificate_number = COALESCE(NULLIF(certificate_number, \'\'), ?)
             WHERE id = ?'
        );

        $seen = [];
        foreach ($lots as $lot) {
            $lotNo = (int) $lot['lot_no'];
            $seen[$lotNo] = true;
            $lotLookup->execute([$auctionId, $lotNo]);
            $dbLot = $lotLookup->fetch(PDO::FETCH_ASSOC) ?: null;
            $invoiceAmount = Money::normalize((string) $lot['invoice_amount']);

            if (isset($existingByLot[$lotNo])) {
                $itemUpd->execute([
                    $dbLot['id'] ?? $existingByLot[$lotNo]['auction_lot_id'],
                    $lot['qty'] ?? 1,
                    $invoiceAmount,
                    $dbLot['start_bid'] ?? $existingByLot[$lotNo]['start_bid'],
                    $dbLot['company_id'] ?? null,
                    $dbLot['certificate_number'] ?? null,
                    (int) $existingByLot[$lotNo]['id'],
                ]);
                continue;
            }

            $itemIns->execute([
                $invoiceId,
                $dbLot['id'] ?? null,
                $lotNo,
                $lot['qty'] ?? 1,
                $invoiceAmount,
                $dbLot['start_bid'] ?? null,
                $dbLot['company_id'] ?? null,
                $dbLot['certificate_number'] ?? null,
                self::defaultCompanyPrice(),
                'INR',
            ]);
        }

        if (!$replaced) {
            return;
        }

        GiftService::ensureTable($pdo);
        $linked = $pdo->prepare('SELECT COUNT(*) FROM settlement_items WHERE invoice_item_id = ?');
        $gift = $pdo->prepare('SELECT COUNT(*) FROM gifts WHERE invoice_item_id = ?');
        $del = $pdo->prepare('DELETE FROM invoice_items WHERE id = ?');
        foreach ($existingByLot as $lotNo => $row) {
            if (isset($seen[$lotNo])) {
                continue;
            }
            // Gift entries are added separately and are not part of the PDF.
            if ($row['auction_lot_id'] === null || (int) $lotNo >= 900000) {
                continue;
            }
            $linked->execute([(int) $row['id']]);
            if ((int) $linked->fetchColumn() > 0) {
                continue;
            }
            $gift->execute([(int) $row['id']]);
            if ((int) $gift->fetchColumn() > 0) {
                continue;
            }
            $del->execute([(int) $row['id']]);
        }
    }

    /** @return list<string> */
    public function previewWarnings(array $parsed, ?array $auctionRow): array
    {
        $warnings = $parsed['warnings'] ?? [];
        if ($auctionRow && !empty($parsed['sale_no']) && (int) $parsed['sale_no'] !== (int) $auctionRow['auction_no']) {
            $warnings[] = 'This invoice is for sale #' . $parsed['sale_no'] . ' but you selected auction #' . $auctionRow['auction_no'];
        }
        if ($auctionRow && !empty($parsed['lots'])) {
            $pdo = Db::pdo();
            $stmt = $pdo->prepare('SELECT lot_no FROM auction_lots WHERE auction_id = ? AND lot_no = ?');
            foreach ($parsed['lots'] as $lot) {
                $stmt->execute([(int) $auctionRow['id'], $lot['lot_no']]);
                if (!$stmt->fetch()) {
                    $warnings[] = 'Lot ' . $lot['lot_no'] . ' not in auction';
                }
            }
        }
        return $warnings;
    }
}
