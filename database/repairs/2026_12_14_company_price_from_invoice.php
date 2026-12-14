<?php
declare(strict_types=1);

/**
 * Settlement amount = invoice PDF line amount (not Final-sheet Price Base).
 * Non-Buy lots: company_price ← invoice_amount.
 * Buy lots keep user-entered company_price.
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Core\Db;
use App\Core\Env;

Env::load(dirname(__DIR__, 2) . '/.env');
$pdo = Db::pdo();

$sql = "UPDATE invoice_items
        SET company_price = invoice_amount,
            price_currency = 'USD'
        WHERE (fulfillment_state IS NULL
               OR fulfillment_state = ''
               OR fulfillment_state = 'hold'
               OR fulfillment_state <> 'buy')
          AND invoice_amount IS NOT NULL";

$n = $pdo->exec($sql);
fwrite(STDOUT, "UPDATED: company_price ← invoice_amount for {$n} non-buy lot(s)\n");
