<?php
declare(strict_types=1);

/**
 * Restore company amounts that an earlier deploy repair set to 0 on
 * Ready for ship / Dispatched lots. Settlement records keep the amount
 * that was paid for each lot.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Core\Db;
use App\Core\Env;
use App\Services\LotState;

Env::load(dirname(__DIR__, 2) . '/.env');
$pdo = Db::pdo();
LotState::ensureColumns($pdo);

$sql = "UPDATE invoice_items ii
        JOIN (
            SELECT invoice_item_id, MAX(amount) AS amount
            FROM settlement_items
            GROUP BY invoice_item_id
        ) si ON si.invoice_item_id = ii.id
        SET ii.company_price = si.amount
        WHERE (ii.company_price IS NULL OR ii.company_price = 0)
          AND si.amount > 0
          AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')";

$n = $pdo->exec($sql);
fwrite(STDOUT, "RESTORED: company_price from settlement for {$n} lot(s)\n");

$check = $pdo->prepare(
    "SELECT ii.id, ii.lot_no, ii.company_price, ii.payment_status, ii.fulfillment_state, i.client_name
     FROM invoice_items ii
     JOIN invoices i ON i.id = ii.invoice_id
     WHERE ii.lot_no = 679 AND i.client_name LIKE '%Bariault%'"
);
$check->execute();
foreach ($check->fetchAll(PDO::FETCH_ASSOC) as $row) {
    fwrite(
        STDOUT,
        "LOT 679 item {$row['id']} {$row['client_name']}: company_price={$row['company_price']} payment={$row['payment_status']} state={$row['fulfillment_state']}\n"
    );
}
