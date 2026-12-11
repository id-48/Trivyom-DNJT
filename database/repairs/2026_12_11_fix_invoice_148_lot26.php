<?php
declare(strict_types=1);

/**
 * One-time repair: Auction 148 / Bidcard 7002 (Meredith Williams)
 * PDF had lots 26 + 809 but parser only saved 809 (wrong hammer).
 * Idempotent — safe to re-run.
 */

use App\Core\Db;
use App\Core\Env;
use App\Services\InvoiceService;
use App\Services\LotState;
use App\Services\Money;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

Env::load(dirname(__DIR__, 2) . '/.env');

$pdo = Db::pdo();
LotState::ensureColumns($pdo);

$auction = $pdo->prepare('SELECT id FROM auctions WHERE auction_no = 148 LIMIT 1');
$auction->execute();
$auctionRow = $auction->fetch(PDO::FETCH_ASSOC);
if (!$auctionRow) {
    fwrite(STDOUT, "SKIP: auction 148 not found\n");
    exit(0);
}
$auctionId = (int) $auctionRow['id'];

$invStmt = $pdo->prepare(
    'SELECT id FROM invoices WHERE auction_id = ? AND bidcard_no = ? LIMIT 1'
);
$invStmt->execute([$auctionId, '7002']);
$invoice = $invStmt->fetch(PDO::FETCH_ASSOC);
if (!$invoice) {
    fwrite(STDOUT, "SKIP: invoice bidcard 7002 for auction 148 not found\n");
    exit(0);
}
$invoiceId = (int) $invoice['id'];

$lot26Auction = $pdo->prepare(
    'SELECT * FROM auction_lots WHERE auction_id = ? AND lot_no = 26 LIMIT 1'
);
$lot26Auction->execute([$auctionId]);
$dbLot26 = $lot26Auction->fetch(PDO::FETCH_ASSOC);
if (!$dbLot26) {
    fwrite(STDERR, "FAIL: auction_lots lot 26 missing for auction 148 (re-upload Excel)\n");
    exit(1);
}

$existing26 = $pdo->prepare(
    'SELECT id FROM invoice_items WHERE invoice_id = ? AND lot_no = 26 LIMIT 1'
);
$existing26->execute([$invoiceId]);
$has26 = (bool) $existing26->fetch(PDO::FETCH_ASSOC);

$item809 = $pdo->prepare(
    'SELECT id, invoice_amount FROM invoice_items WHERE invoice_id = ? AND lot_no = 809 LIMIT 1'
);
$item809->execute([$invoiceId]);
$row809 = $item809->fetch(PDO::FETCH_ASSOC);

Db::begin();
try {
    if ($row809 && Money::normalize((string) $row809['invoice_amount']) === '47.50') {
        $pdo->prepare('UPDATE invoice_items SET invoice_amount = ? WHERE id = ?')
            ->execute(['150.00', (int) $row809['id']]);
        fwrite(STDOUT, "FIXED: lot 809 invoice_amount 47.50 → 150.00\n");
    }

    if (!$has26) {
        $ins = $pdo->prepare(
            'INSERT INTO invoice_items (
                invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                company_id, certificate_number, company_price, price_currency, payment_status, fulfillment_state
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $ins->execute([
            $invoiceId,
            (int) $dbLot26['id'],
            26,
            1,
            '47.50',
            $dbLot26['start_bid'] !== null ? Money::normalize((string) $dbLot26['start_bid']) : null,
            $dbLot26['company_id'] !== null ? (int) $dbLot26['company_id'] : null,
            $dbLot26['certificate_number'] !== null && $dbLot26['certificate_number'] !== ''
                ? (string) $dbLot26['certificate_number']
                : null,
            InvoiceService::defaultCompanyPrice($dbLot26),
            'INR',
            'unpaid',
            'ordered',
        ]);
        fwrite(STDOUT, "INSERTED: invoice lot 26 (hammer \$47.50) for Meredith Williams / auction 148\n");
    } else {
        fwrite(STDOUT, "OK: lot 26 already on invoice\n");
    }

    Db::commit();
    fwrite(STDOUT, "DONE invoice_id={$invoiceId}\n");
} catch (Throwable $e) {
    Db::rollBack();
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    exit(1);
}
