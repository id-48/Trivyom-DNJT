<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PDO;

final class SettlementService
{
    /**
     * @param list<int> $itemIds
     * @return array{settlement_id:int,total_amount:string}
     */
    public function settle(int $companyId, int $invoiceId, array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));
        if ($itemIds === []) {
            throw new \InvalidArgumentException('Select at least one lot');
        }

        $pdo = Db::pdo();
        Db::begin();
        try {
            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $params = array_merge([$companyId, $invoiceId], $itemIds);
            $sql = "SELECT id, company_price, payment_status, company_id, invoice_id
                    FROM invoice_items
                    WHERE company_id = ? AND invoice_id = ? AND id IN ({$placeholders})
                    FOR UPDATE";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($rows) !== count($itemIds)) {
                throw new \InvalidArgumentException('One or more lots are invalid for this company/bill');
            }

            $total = '0.00';
            foreach ($rows as $row) {
                if ($row['payment_status'] === 'paid') {
                    throw new \InvalidArgumentException('Lot already paid (item #' . $row['id'] . ')');
                }
                $total = Money::add($total, Money::normalize((string) ($row['company_price'] ?? '0')));
            }

            $ins = $pdo->prepare('INSERT INTO settlements (company_id, invoice_id, total_amount) VALUES (?, ?, ?)');
            $ins->execute([$companyId, $invoiceId, $total]);
            $settlementId = (int) $pdo->lastInsertId();

            $si = $pdo->prepare('INSERT INTO settlement_items (settlement_id, invoice_item_id, amount) VALUES (?, ?, ?)');
            $upd = $pdo->prepare("UPDATE invoice_items SET payment_status = 'paid', paid_at = NOW() WHERE id = ? AND payment_status = 'unpaid'");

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
}
