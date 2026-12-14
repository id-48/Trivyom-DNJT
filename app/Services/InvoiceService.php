<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PDO;

final class InvoiceService
{
    /**
     * Settlement / company amount = invoice PDF line amount (not Final-sheet Price Base).
     * Buy state overrides this to 0 until the user enters a price.
     */
    public static function defaultCompanyPrice(null|string|array $invoiceAmountOrLot = null): ?string
    {
        // Legacy callers passed auction_lot row — ignore Price Base; amount comes from invoice.
        if (is_array($invoiceAmountOrLot)) {
            return null;
        }
        if ($invoiceAmountOrLot === null || $invoiceAmountOrLot === '') {
            return null;
        }
        return Money::normalize((string) $invoiceAmountOrLot);
    }

    /**
     * @param array<string, mixed> $parsed
     * @param array<string, mixed> $clientOverrides
     * @return array{invoice_id:int}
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

        $dup = $pdo->prepare('SELECT id FROM invoices WHERE auction_id = ? AND bidcard_no = ?');
        $dup->execute([$auctionId, $bidcard]);
        if ($dup->fetch()) {
            throw new \InvalidArgumentException(
                'Invoice for bidcard ' . $bidcard . ' already exists in auction #' . $auctionRow['auction_no']
            );
        }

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

        Db::begin();
        try {
            $ins = $pdo->prepare(
                'INSERT INTO invoices (
                    auction_id, bidcard_no, client_name, client_email, client_phone, client_address,
                    sale_no, auction_date, hibid_invoice_no, settlement_amount, balance_amount, status,
                    lot_total, buyers_premium_total, charges_total, receipts_total, surcharge_total, customer_balance,
                    pdf_name, pdf_path
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $clientName = (string) ($clientOverrides['client_name'] ?? $parsed['client_name'] ?? 'Unknown');
            $ins->execute([
                $auctionId,
                $bidcard,
                $clientName,
                $clientOverrides['client_email'] ?? $parsed['client_email'],
                $clientOverrides['client_phone'] ?? $parsed['client_phone'],
                $clientOverrides['client_address'] ?? $parsed['client_address'],
                $parsed['sale_no'],
                $parsed['auction_date'],
                $parsed['hibid_invoice_no'],
                Money::normalize((string) ($parsed['settlement_amount'] ?? '0')),
                Money::normalize((string) ($parsed['balance_amount'] ?? '0')),
                $parsed['status'] === 'paid' ? 'paid' : 'unpaid',
                Money::normalize((string) ($parsed['lot_total'] ?? '0')),
                Money::normalize((string) ($parsed['buyers_premium_total'] ?? '0')),
                Money::normalize((string) ($parsed['charges_total'] ?? '0')),
                $parsed['receipts_total'] !== null ? Money::normalize((string) $parsed['receipts_total']) : null,
                $parsed['surcharge_total'] !== null ? Money::normalize((string) $parsed['surcharge_total']) : null,
                Money::normalize((string) ($parsed['customer_balance'] ?? '0')),
                (string) $file['name'],
                $rel,
            ]);
            $invoiceId = (int) $pdo->lastInsertId();

            $lotLookup = $pdo->prepare('SELECT * FROM auction_lots WHERE auction_id = ? AND lot_no = ?');
            $itemIns = $pdo->prepare(
                'INSERT INTO invoice_items (
                    invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                    company_id, certificate_number, company_price, price_currency, payment_status
                ) VALUES (?,?,?,?,?,?,?,?,?,?,\'unpaid\')'
            );

            foreach ($parsed['lots'] as $lot) {
                $lotLookup->execute([$auctionId, $lot['lot_no']]);
                $dbLot = $lotLookup->fetch(PDO::FETCH_ASSOC) ?: null;
                $invoiceAmount = Money::normalize((string) $lot['invoice_amount']);
                $itemIns->execute([
                    $invoiceId,
                    $dbLot['id'] ?? null,
                    $lot['lot_no'],
                    $lot['qty'] ?? 1,
                    $invoiceAmount,
                    $dbLot['start_bid'] ?? null,
                    $dbLot['company_id'] ?? null,
                    $dbLot['certificate_number'] ?? null,
                    self::defaultCompanyPrice($invoiceAmount),
                    'INR',
                ]);
            }

            Db::commit();
            return ['invoice_id' => $invoiceId, 'warnings' => $warnings];
        } catch (\Throwable $e) {
            Db::rollBack();
            if (is_file($abs)) {
                @unlink($abs);
            }
            throw $e;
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
