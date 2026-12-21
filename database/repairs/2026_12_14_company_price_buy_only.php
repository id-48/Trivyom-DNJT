<?php
declare(strict_types=1);

/**
 * Company settlement amount is entered on Buy and kept through Ready for ship / Dispatched.
 * States before Buy stay at 0.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Core\Db;
use App\Core\Env;
use App\Services\LotState;

Env::load(dirname(__DIR__, 2) . '/.env');
$pdo = Db::pdo();
LotState::ensureColumns($pdo);

$sql = "UPDATE invoice_items
        SET company_price = 0.00,
            price_currency = 'INR'
        WHERE fulfillment_state IS NULL
           OR fulfillment_state = ''
           OR fulfillment_state IN ('hold', 'ordered', 'sent_to_office', 'office_received')";

$n = $pdo->exec($sql);
fwrite(STDOUT, "UPDATED: company_price = 0 for {$n} pre-Buy lot(s)\n");
