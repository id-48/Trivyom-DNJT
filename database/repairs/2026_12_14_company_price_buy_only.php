<?php
declare(strict_types=1);

/**
 * Settlement company_price is Buy-only (user-entered).
 * Non-Buy lots → company_price = 0 (not invoice amount / Price Base).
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
           OR fulfillment_state = 'hold'
           OR fulfillment_state <> 'buy'";

$n = $pdo->exec($sql);
fwrite(STDOUT, "UPDATED: company_price = 0 for {$n} non-Buy lot(s)\n");
