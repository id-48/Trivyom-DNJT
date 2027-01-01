<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PDO;

final class SettlementService
{
    /**
     * Mark selected company lots paid using each item's company_price (invoice amount / Buy entry).
     *
     * @param list<int> $itemIds
     * @return array{settlement_id:int,total_amount:string}
     */
    public function settle(int $companyId, array $itemIds, ?string $billNo = null): array
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
        if ($itemIds === []) {
            throw new \InvalidArgumentException('Select at least one lot');
        }

        $billNo = $billNo !== null ? trim($billNo) : '';
        if ($billNo === '') {
            $billNo = null;
        }

        $pdo = Db::pdo();
        self::ensureBillNoColumn($pdo);
        LotState::ensureColumns($pdo);
        GiftService::ensureTable($pdo);
        StockService::ensureTable($pdo);
        Db::begin();
        try {
            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $params = array_merge([$companyId], $itemIds);
            $sql = "SELECT ii.id, ii.lot_no, ii.company_price, ii.payment_status, ii.company_id, ii.invoice_id,
                           ii.fulfillment_state, i.status AS invoice_status,
                           (EXISTS (SELECT 1 FROM gifts g WHERE g.invoice_item_id = ii.id) OR ii.lot_no >= 900000) AS is_gift,
                           (EXISTS (SELECT 1 FROM stocks s WHERE s.invoice_item_id = ii.id) OR (ii.lot_no >= 800000 AND ii.lot_no < 900000)) AS is_stock,
                           (SELECT g.amount FROM gifts g WHERE g.invoice_item_id = ii.id ORDER BY g.id DESC LIMIT 1) AS gift_amount,
                           (SELECT s.amount FROM stocks s WHERE s.invoice_item_id = ii.id ORDER BY s.id DESC LIMIT 1) AS stock_amount
                    FROM invoice_items ii
                    JOIN invoices i ON i.id = ii.invoice_id
                    WHERE ii.company_id = ? AND ii.id IN ({$placeholders})
                    FOR UPDATE";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($rows) !== count($itemIds)) {
                throw new \InvalidArgumentException('One or more lots are invalid for this company');
            }

            $total = '0.00';
            $firstInvoiceId = null;
            foreach ($rows as $row) {
                if ($row['payment_status'] === 'paid') {
                    throw new \InvalidArgumentException('Lot already paid (item #' . $row['id'] . ')');
                }
                $isGift = (int) ($row['is_gift'] ?? 0) === 1;
                $isStock = (int) ($row['is_stock'] ?? 0) === 1;
                if ($isStock) {
                    $isGift = false;
                }
                $special = $isGift || $isStock;
                if (!$special && ($row['invoice_status'] ?? '') !== 'paid') {
                    throw new \InvalidArgumentException(
                        'Invoice must be Paid before settling lot #' . $row['id']
                    );
                }
                $state = LotState::normalize((string) ($row['fulfillment_state'] ?? ''));
                if (!$special && !in_array($state, [LotState::BUY, LotState::READY_FOR_SHIP, LotState::DISPATCHED], true)) {
                    throw new \InvalidArgumentException(
                        'Only Buy lots can be settled (item #' . $row['id'] . ')'
                    );
                }
                $amount = Money::normalize((string) ($row['company_price'] ?? '0'));
                if ($isGift && bccomp($amount, '0.00', 2) <= 0 && $row['gift_amount'] !== null) {
                    $amount = Money::normalize((string) $row['gift_amount']);
                    $row['company_price'] = $amount;
                    $pdo->prepare('UPDATE invoice_items SET company_price = ? WHERE id = ?')
                        ->execute([$amount, (int) $row['id']]);
                }
                if ($isStock && bccomp($amount, '0.00', 2) <= 0 && $row['stock_amount'] !== null) {
                    $amount = Money::normalize((string) $row['stock_amount']);
                    $row['company_price'] = $amount;
                    $pdo->prepare('UPDATE invoice_items SET company_price = ? WHERE id = ?')
                        ->execute([$amount, (int) $row['id']]);
                }
                if (bccomp($amount, '0.00', 2) <= 0) {
                    throw new \InvalidArgumentException(
                        'Enter Buy amount on the invoice lot before settling (item #' . $row['id'] . ')'
                    );
                }
                $total = Money::add($total, $amount);
                if ($firstInvoiceId === null && !empty($row['invoice_id'])) {
                    $firstInvoiceId = (int) $row['invoice_id'];
                }
            }

            $ins = $pdo->prepare(
                'INSERT INTO settlements (company_id, invoice_id, bill_no, total_amount) VALUES (?, ?, ?, ?)'
            );
            $ins->execute([$companyId, $firstInvoiceId, $billNo, $total]);
            $settlementId = (int) $pdo->lastInsertId();

            $si = $pdo->prepare('INSERT INTO settlement_items (settlement_id, invoice_item_id, amount) VALUES (?, ?, ?)');
            $upd = $pdo->prepare(
                "UPDATE invoice_items SET payment_status = 'paid', paid_at = NOW() WHERE id = ? AND payment_status = 'unpaid'"
            );

            foreach ($rows as $row) {
                $amount = Money::normalize((string) ($row['company_price'] ?? '0'));
                $si->execute([$settlementId, (int) $row['id'], $amount]);
                $upd->execute([(int) $row['id']]);
                if ($upd->rowCount() !== 1) {
                    throw new \InvalidArgumentException('Could not mark lot paid (race)');
                }
            }

            Db::commit();
            return ['settlement_id' => $settlementId, 'total_amount' => $total];
        } catch (\Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    private static function ensureBillNoColumn(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            $check = $pdo->query("SHOW COLUMNS FROM settlements LIKE 'bill_no'");
            if ($check && $check->fetch()) {
                return;
            }
            $pdo->exec('ALTER TABLE settlements ADD COLUMN bill_no VARCHAR(80) NULL AFTER invoice_id');
        } catch (\Throwable $e) {
            // Column may already exist on concurrent deploy
        }
    }
}
