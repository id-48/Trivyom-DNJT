<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PDO;

final class GiftService
{
    public static function ensureTable(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $check = $pdo->query("SHOW TABLES LIKE 'gifts'");
        if (!$check || !$check->fetchColumn()) {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS gifts (
                  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                  auction_id INT UNSIGNED NOT NULL,
                  invoice_id INT UNSIGNED NULL,
                  invoice_item_id INT UNSIGNED NULL,
                  client_name VARCHAR(190) NOT NULL,
                  bidcard_no VARCHAR(40) NULL,
                  company_id INT UNSIGNED NOT NULL,
                  amount DECIMAL(12,2) NOT NULL,
                  notes TEXT NULL,
                  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  KEY idx_gift_company (company_id),
                  KEY idx_gift_auction (auction_id),
                  KEY idx_gift_item (invoice_item_id),
                  CONSTRAINT fk_gift_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE RESTRICT,
                  CONSTRAINT fk_gift_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
                  CONSTRAINT fk_gift_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } else {
            try {
                $col = $pdo->query("SHOW COLUMNS FROM gifts LIKE 'invoice_item_id'");
                if (!$col || !$col->fetch()) {
                    $pdo->exec('ALTER TABLE gifts ADD COLUMN invoice_item_id INT UNSIGNED NULL AFTER invoice_id');
                    $pdo->exec('ALTER TABLE gifts ADD KEY idx_gift_item (invoice_item_id)');
                }
            } catch (\Throwable) {
                /* ignore race / already exists */
            }
        }
        $done = true;
        self::linkMissingGiftItems($pdo);
    }

    /**
     * Older gifts can exist without an invoice diamond row.
     * Give those gifts an invoice item so Settlement can select and pay them.
     */
    public static function linkMissingGiftItems(PDO $pdo): void
    {
        LotState::ensureColumns($pdo);
        $stmt = $pdo->query(
            'SELECT g.* FROM gifts g
             LEFT JOIN invoice_items ii ON ii.id = g.invoice_item_id
             WHERE g.invoice_id IS NOT NULL AND (g.invoice_item_id IS NULL OR ii.id IS NULL)'
        );
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($rows === []) {
            return;
        }

        $invoiceExists = $pdo->prepare('SELECT id FROM invoices WHERE id = ?');
        $nextLot = $pdo->prepare(
            'SELECT COALESCE(MAX(lot_no), 900000) FROM invoice_items WHERE invoice_id = ? AND lot_no >= 900000'
        );
        $itemIns = $pdo->prepare(
            'INSERT INTO invoice_items (
                invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                company_id, certificate_number, company_price, price_currency,
                payment_status, fulfillment_state, notes
            ) VALUES (?,NULL,?,1,\'0.00\',NULL,?,NULL,?,\'INR\',\'unpaid\',?,?)'
        );
        $link = $pdo->prepare('UPDATE gifts SET invoice_item_id = ? WHERE id = ?');

        foreach ($rows as $gift) {
            $invoiceId = (int) $gift['invoice_id'];
            $invoiceExists->execute([$invoiceId]);
            if (!$invoiceExists->fetch()) {
                continue;
            }
            $nextLot->execute([$invoiceId]);
            $lotNo = ((int) $nextLot->fetchColumn()) + 1;
            $notes = trim((string) ($gift['notes'] ?? ''));
            $itemIns->execute([
                $invoiceId,
                $lotNo,
                (int) $gift['company_id'],
                Money::normalize((string) $gift['amount']),
                LotState::BUY,
                $notes !== '' ? 'Gift — ' . $notes : 'Gift',
            ]);
            $link->execute([(int) $pdo->lastInsertId(), (int) $gift['id']]);
        }
    }

    /**
     * Next synthetic lot_no for gift diamonds on an invoice (900001+).
     */
    private function nextGiftLotNo(PDO $pdo, int $invoiceId): int
    {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(lot_no), 900000) FROM invoice_items WHERE invoice_id = ? AND lot_no >= 900000'
        );
        $stmt->execute([$invoiceId]);
        return ((int) $stmt->fetchColumn()) + 1;
    }

    /**
     * @return array{id:int, invoice_id:int, invoice_item_id:int, lot_no:int}
     */
    public function create(array $data): array
    {
        $pdo = Db::pdo();
        self::ensureTable($pdo);
        LotState::ensureColumns($pdo);

        $auctionId = (int) ($data['auction_id'] ?? 0);
        $companyId = (int) ($data['company_id'] ?? 0);
        $clientName = trim((string) ($data['client_name'] ?? ''));
        $bidcard = trim((string) ($data['bidcard_no'] ?? ''));
        $invoiceId = isset($data['invoice_id']) && $data['invoice_id'] !== '' && $data['invoice_id'] !== null
            ? (int) $data['invoice_id']
            : 0;
        $amountRaw = preg_replace('/[^0-9.]/', '', (string) ($data['amount'] ?? '')) ?? '';
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($auctionId <= 0) {
            throw new \InvalidArgumentException('Auction is required');
        }
        if ($invoiceId <= 0) {
            throw new \InvalidArgumentException('Client invoice is required');
        }
        if ($companyId <= 0) {
            throw new \InvalidArgumentException('Company is required');
        }
        if ($amountRaw === '' || !is_numeric($amountRaw)) {
            throw new \InvalidArgumentException('Amount must be a number');
        }
        $amount = Money::normalize($amountRaw);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero');
        }

        $a = $pdo->prepare('SELECT id FROM auctions WHERE id = ?');
        $a->execute([$auctionId]);
        if (!$a->fetch()) {
            throw new \InvalidArgumentException('Auction not found');
        }
        $c = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
        $c->execute([$companyId]);
        if (!$c->fetch()) {
            throw new \InvalidArgumentException('Company not found');
        }

        $i = $pdo->prepare('SELECT id, client_name, bidcard_no FROM invoices WHERE id = ? AND auction_id = ?');
        $i->execute([$invoiceId, $auctionId]);
        $inv = $i->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            throw new \InvalidArgumentException('Client invoice not found for this auction');
        }
        if ($clientName === '') {
            $clientName = (string) $inv['client_name'];
        }
        if ($bidcard === '') {
            $bidcard = (string) ($inv['bidcard_no'] ?? '');
        }

        $itemNotes = $notes !== '' ? 'Gift — ' . $notes : 'Gift';
        $lotNo = $this->nextGiftLotNo($pdo, $invoiceId);

        Db::begin();
        try {
            $itemIns = $pdo->prepare(
                'INSERT INTO invoice_items (
                    invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                    company_id, certificate_number, company_price, price_currency,
                    payment_status, fulfillment_state, notes
                ) VALUES (?,?,?,?,?,?,?,?,?,?,\'unpaid\',?,?)'
            );
            $itemIns->execute([
                $invoiceId,
                null,
                $lotNo,
                1,
                '0.00',
                null,
                $companyId,
                null,
                $amount,
                'INR',
                LotState::BUY,
                $itemNotes,
            ]);
            $itemId = (int) $pdo->lastInsertId();

            $ins = $pdo->prepare(
                'INSERT INTO gifts (auction_id, invoice_id, invoice_item_id, client_name, bidcard_no, company_id, amount, notes)
                 VALUES (?,?,?,?,?,?,?,?)'
            );
            $ins->execute([
                $auctionId,
                $invoiceId,
                $itemId,
                $clientName,
                $bidcard !== '' ? $bidcard : null,
                $companyId,
                $amount,
                $notes !== '' ? $notes : null,
            ]);
            $giftId = (int) $pdo->lastInsertId();

            Db::commit();
            return [
                'id' => $giftId,
                'invoice_id' => $invoiceId,
                'invoice_item_id' => $itemId,
                'lot_no' => $lotNo,
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    /**
     * @return array{id:int, invoice_id:int, invoice_item_id:int}
     */
    public function update(int $id, array $data): array
    {
        $pdo = Db::pdo();
        self::ensureTable($pdo);
        LotState::ensureColumns($pdo);

        $gift = $this->find($pdo, $id);
        if ($this->isLocked($pdo, isset($gift['invoice_item_id']) ? (int) $gift['invoice_item_id'] : 0)) {
            throw new \InvalidArgumentException('This gift is already settled and cannot be edited');
        }

        $parsed = $this->parseInput($pdo, $data);
        $itemNotes = $parsed['notes'] !== '' ? 'Gift — ' . $parsed['notes'] : 'Gift';
        $itemId = (int) ($gift['invoice_item_id'] ?? 0);
        $currentInvoiceId = (int) ($gift['invoice_id'] ?? 0);

        Db::begin();
        try {
            if ($itemId > 0) {
                $exists = $pdo->prepare('SELECT id FROM invoice_items WHERE id = ?');
                $exists->execute([$itemId]);
                if (!$exists->fetch()) {
                    $itemId = 0;
                }
            }

            if ($itemId <= 0) {
                $lotNo = $this->nextGiftLotNo($pdo, $parsed['invoice_id']);
                $itemId = $this->insertItem($pdo, $parsed['invoice_id'], $lotNo, $parsed['company_id'], $parsed['amount'], $itemNotes);
            } elseif ($parsed['invoice_id'] !== $currentInvoiceId) {
                $lotNo = $this->nextGiftLotNo($pdo, $parsed['invoice_id']);
                $pdo->prepare(
                    'UPDATE invoice_items
                     SET invoice_id = ?, lot_no = ?, company_id = ?, company_price = ?, notes = ?, fulfillment_state = ?
                     WHERE id = ?'
                )->execute([
                    $parsed['invoice_id'],
                    $lotNo,
                    $parsed['company_id'],
                    $parsed['amount'],
                    $itemNotes,
                    LotState::BUY,
                    $itemId,
                ]);
            } else {
                $pdo->prepare(
                    'UPDATE invoice_items
                     SET company_id = ?, company_price = ?, notes = ?, fulfillment_state = ?
                     WHERE id = ?'
                )->execute([
                    $parsed['company_id'],
                    $parsed['amount'],
                    $itemNotes,
                    LotState::BUY,
                    $itemId,
                ]);
            }

            $pdo->prepare(
                'UPDATE gifts
                 SET auction_id = ?, invoice_id = ?, invoice_item_id = ?, client_name = ?, bidcard_no = ?,
                     company_id = ?, amount = ?, notes = ?
                 WHERE id = ?'
            )->execute([
                $parsed['auction_id'],
                $parsed['invoice_id'],
                $itemId,
                $parsed['client_name'],
                $parsed['bidcard'] !== '' ? $parsed['bidcard'] : null,
                $parsed['company_id'],
                $parsed['amount'],
                $parsed['notes'] !== '' ? $parsed['notes'] : null,
                $id,
            ]);

            Db::commit();
            return [
                'id' => $id,
                'invoice_id' => $parsed['invoice_id'],
                'invoice_item_id' => $itemId,
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    public function delete(int $id): void
    {
        $pdo = Db::pdo();
        self::ensureTable($pdo);
        $gift = $this->find($pdo, $id);
        $itemId = (int) ($gift['invoice_item_id'] ?? 0);
        if ($this->isLocked($pdo, $itemId)) {
            throw new \InvalidArgumentException('This gift is already settled and cannot be deleted');
        }

        Db::begin();
        try {
            $pdo->prepare('DELETE FROM gifts WHERE id = ?')->execute([$id]);
            if ($itemId > 0) {
                $pdo->prepare('DELETE FROM invoice_items WHERE id = ?')->execute([$itemId]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function find(PDO $pdo, int $id): array
    {
        $stmt = $pdo->prepare('SELECT * FROM gifts WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \InvalidArgumentException('Gift not found');
        }
        return $row;
    }

    private function isLocked(PDO $pdo, int $itemId): bool
    {
        if ($itemId <= 0) {
            return false;
        }
        $status = $pdo->prepare('SELECT payment_status FROM invoice_items WHERE id = ?');
        $status->execute([$itemId]);
        if ($status->fetchColumn() === 'paid') {
            return true;
        }
        $linked = $pdo->prepare('SELECT COUNT(*) FROM settlement_items WHERE invoice_item_id = ?');
        $linked->execute([$itemId]);
        return (int) $linked->fetchColumn() > 0;
    }

    /**
     * @return array{auction_id:int,invoice_id:int,company_id:int,client_name:string,bidcard:string,amount:string,notes:string}
     */
    private function parseInput(PDO $pdo, array $data): array
    {
        $auctionId = (int) ($data['auction_id'] ?? 0);
        $companyId = (int) ($data['company_id'] ?? 0);
        $clientName = trim((string) ($data['client_name'] ?? ''));
        $bidcard = trim((string) ($data['bidcard_no'] ?? ''));
        $invoiceId = isset($data['invoice_id']) && $data['invoice_id'] !== '' && $data['invoice_id'] !== null
            ? (int) $data['invoice_id']
            : 0;
        $amountRaw = preg_replace('/[^0-9.]/', '', (string) ($data['amount'] ?? '')) ?? '';
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($auctionId <= 0) {
            throw new \InvalidArgumentException('Auction is required');
        }
        if ($invoiceId <= 0) {
            throw new \InvalidArgumentException('Client invoice is required');
        }
        if ($companyId <= 0) {
            throw new \InvalidArgumentException('Company is required');
        }
        if ($amountRaw === '' || !is_numeric($amountRaw)) {
            throw new \InvalidArgumentException('Amount must be a number');
        }
        $amount = Money::normalize($amountRaw);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero');
        }

        $a = $pdo->prepare('SELECT id FROM auctions WHERE id = ?');
        $a->execute([$auctionId]);
        if (!$a->fetch()) {
            throw new \InvalidArgumentException('Auction not found');
        }
        $c = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
        $c->execute([$companyId]);
        if (!$c->fetch()) {
            throw new \InvalidArgumentException('Company not found');
        }

        $i = $pdo->prepare('SELECT id, client_name, bidcard_no FROM invoices WHERE id = ? AND auction_id = ?');
        $i->execute([$invoiceId, $auctionId]);
        $inv = $i->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            throw new \InvalidArgumentException('Client invoice not found for this auction');
        }
        if ($clientName === '') {
            $clientName = (string) $inv['client_name'];
        }
        if ($bidcard === '') {
            $bidcard = (string) ($inv['bidcard_no'] ?? '');
        }

        return [
            'auction_id' => $auctionId,
            'invoice_id' => $invoiceId,
            'company_id' => $companyId,
            'client_name' => $clientName,
            'bidcard' => $bidcard,
            'amount' => $amount,
            'notes' => $notes,
        ];
    }

    private function insertItem(
        PDO $pdo,
        int $invoiceId,
        int $lotNo,
        int $companyId,
        string $amount,
        string $notes
    ): int {
        $itemIns = $pdo->prepare(
            'INSERT INTO invoice_items (
                invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                company_id, certificate_number, company_price, price_currency,
                payment_status, fulfillment_state, notes
            ) VALUES (?,?,?,?,?,?,?,?,?,?,\'unpaid\',?,?)'
        );
        $itemIns->execute([
            $invoiceId,
            null,
            $lotNo,
            1,
            '0.00',
            null,
            $companyId,
            null,
            $amount,
            'INR',
            LotState::BUY,
            $notes,
        ]);
        return (int) $pdo->lastInsertId();
    }
}
