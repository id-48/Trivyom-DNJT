<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PDO;

final class StockService
{
    public const INTERNAL_AUCTION_NO = 0;
    public const INTERNAL_BIDCARD = 'STOCK';
    public const LOT_BASE = 800000;

    public static function ensureTable(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS stock_shapes (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              name VARCHAR(120) NOT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              UNIQUE KEY uq_stock_shape_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS stocks (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              company_id INT UNSIGNED NOT NULL,
              shape_id INT UNSIGNED NULL,
              amount DECIMAL(12,2) NOT NULL,
              carat DECIMAL(12,3) NOT NULL DEFAULT 0.000,
              notes TEXT NULL,
              invoice_id INT UNSIGNED NULL,
              invoice_item_id INT UNSIGNED NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              KEY idx_stock_company (company_id),
              KEY idx_stock_shape (shape_id),
              KEY idx_stock_item (invoice_item_id),
              CONSTRAINT fk_stock_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT,
              CONSTRAINT fk_stock_shape FOREIGN KEY (shape_id) REFERENCES stock_shapes(id) ON DELETE RESTRICT,
              CONSTRAINT fk_stock_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::ensureStockColumns($pdo);
        $done = true;
        self::ensureInternalInvoice($pdo);
        self::linkMissingStockItems($pdo);
    }

    private static function ensureStockColumns(PDO $pdo): void
    {
        $cols = [
            'shape_id' => 'ALTER TABLE stocks ADD COLUMN shape_id INT UNSIGNED NULL AFTER company_id',
            'carat' => 'ALTER TABLE stocks ADD COLUMN carat DECIMAL(12,3) NOT NULL DEFAULT 0.000 AFTER amount',
        ];
        foreach ($cols as $name => $sql) {
            try {
                $check = $pdo->query('SHOW COLUMNS FROM stocks LIKE ' . $pdo->quote($name));
                if ($check && $check->fetch()) {
                    continue;
                }
                $pdo->exec($sql);
            } catch (\Throwable) {
                /* ignore race / already exists */
            }
        }
        try {
            $idx = $pdo->query("SHOW INDEX FROM stocks WHERE Key_name = 'idx_stock_shape'");
            if (!$idx || !$idx->fetch()) {
                $pdo->exec('ALTER TABLE stocks ADD KEY idx_stock_shape (shape_id)');
            }
        } catch (\Throwable) {
            /* ignore */
        }
        try {
            $fk = $pdo->query(
                "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stocks' AND CONSTRAINT_NAME = 'fk_stock_shape'"
            );
            if (!$fk || !$fk->fetch()) {
                $pdo->exec(
                    'ALTER TABLE stocks ADD CONSTRAINT fk_stock_shape FOREIGN KEY (shape_id) REFERENCES stock_shapes(id) ON DELETE RESTRICT'
                );
            }
        } catch (\Throwable) {
            /* ignore */
        }
    }

    public static function normalizeCarat(?string $raw): string
    {
        $n = str_replace([',', ' '], '', (string) $raw);
        if ($n === '' || !is_numeric($n)) {
            return '0.000';
        }
        return number_format((float) $n, 3, '.', '');
    }

    /** @return list<array{id:int,name:string}> */
    public function shapes(?string $q = null): array
    {
        $pdo = Db::pdo();
        self::ensureTable($pdo);
        $q = trim((string) $q);
        if ($q !== '') {
            $stmt = $pdo->prepare('SELECT id, name FROM stock_shapes WHERE name LIKE ? ORDER BY name ASC LIMIT 100');
            $stmt->execute(['%' . $q . '%']);
        } else {
            $stmt = $pdo->query('SELECT id, name FROM stock_shapes ORDER BY name ASC LIMIT 200');
        }
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
        ], $rows);
    }

    /** @return array{id:int,name:string} */
    public function createShape(string $name): array
    {
        $pdo = Db::pdo();
        self::ensureTable($pdo);
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Shape name is required');
        }
        if (mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('Shape name is too long');
        }
        $existing = $pdo->prepare('SELECT id, name FROM stock_shapes WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $existing->execute([$name]);
        $row = $existing->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }
        $pdo->prepare('INSERT INTO stock_shapes (name) VALUES (?)')->execute([$name]);
        return ['id' => (int) $pdo->lastInsertId(), 'name' => $name];
    }

    public static function isInternalAuctionNo(int $auctionNo): bool
    {
        return $auctionNo === self::INTERNAL_AUCTION_NO;
    }

    /** @return array{auction_id:int,invoice_id:int} */
    public static function ensureInternalInvoice(PDO $pdo): array
    {
        LotState::ensureColumns($pdo);

        $auction = $pdo->prepare('SELECT id FROM auctions WHERE auction_no = ?');
        $auction->execute([self::INTERNAL_AUCTION_NO]);
        $auctionId = (int) ($auction->fetchColumn() ?: 0);
        if ($auctionId <= 0) {
            $pdo->prepare(
                'INSERT INTO auctions (auction_no, file_name, file_path, total_lots) VALUES (?,?,?,0)'
            )->execute([self::INTERNAL_AUCTION_NO, 'stock', 'stock']);
            $auctionId = (int) $pdo->lastInsertId();
        }

        $invoice = $pdo->prepare('SELECT id FROM invoices WHERE auction_id = ? AND bidcard_no = ?');
        $invoice->execute([$auctionId, self::INTERNAL_BIDCARD]);
        $invoiceId = (int) ($invoice->fetchColumn() ?: 0);
        if ($invoiceId <= 0) {
            $pdo->prepare(
                "INSERT INTO invoices (
                    auction_id, bidcard_no, client_name, status, pdf_name, pdf_path
                 ) VALUES (?,?,?,'paid',?,?)"
            )->execute([$auctionId, self::INTERNAL_BIDCARD, 'Stock', 'stock', 'stock']);
            $invoiceId = (int) $pdo->lastInsertId();
        } else {
            $pdo->prepare("UPDATE invoices SET status = 'paid' WHERE id = ? AND status <> 'paid'")
                ->execute([$invoiceId]);
        }

        return ['auction_id' => $auctionId, 'invoice_id' => $invoiceId];
    }

    public static function linkMissingStockItems(PDO $pdo): void
    {
        $stmt = $pdo->query(
            'SELECT s.* FROM stocks s
             LEFT JOIN invoice_items ii ON ii.id = s.invoice_item_id
             WHERE s.invoice_item_id IS NULL OR ii.id IS NULL'
        );
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($rows === []) {
            return;
        }

        $internal = self::ensureInternalInvoice($pdo);
        $itemIns = $pdo->prepare(
            'INSERT INTO invoice_items (
                invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                company_id, certificate_number, company_price, price_currency,
                payment_status, fulfillment_state, notes
            ) VALUES (?,NULL,?,1,\'0.00\',NULL,?,NULL,?,\'INR\',\'unpaid\',?,?)'
        );
        $link = $pdo->prepare('UPDATE stocks SET invoice_id = ?, invoice_item_id = ? WHERE id = ?');

        foreach ($rows as $stock) {
            $lotNo = self::nextStockLotNo($pdo, $internal['invoice_id']);
            $notes = trim((string) ($stock['notes'] ?? ''));
            $itemIns->execute([
                $internal['invoice_id'],
                $lotNo,
                (int) $stock['company_id'],
                Money::normalize((string) $stock['amount']),
                LotState::BUY,
                $notes !== '' ? 'Stock — ' . $notes : 'Stock',
            ]);
            $link->execute([$internal['invoice_id'], (int) $pdo->lastInsertId(), (int) $stock['id']]);
        }
    }

    private static function nextStockLotNo(PDO $pdo, int $invoiceId): int
    {
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(lot_no), ?) FROM invoice_items WHERE invoice_id = ? AND lot_no >= ? AND lot_no < ?'
        );
        $stmt->execute([self::LOT_BASE, $invoiceId, self::LOT_BASE, 900000]);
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

        $companyId = (int) ($data['company_id'] ?? 0);
        $shapeId = (int) ($data['shape_id'] ?? 0);
        $amountRaw = preg_replace('/[^0-9.]/', '', (string) ($data['amount'] ?? '')) ?? '';
        $caratRaw = preg_replace('/[^0-9.]/', '', (string) ($data['carat'] ?? '')) ?? '';
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($companyId <= 0) {
            throw new \InvalidArgumentException('Company is required');
        }
        if ($shapeId <= 0) {
            throw new \InvalidArgumentException('Shape is required');
        }
        if ($amountRaw === '' || !is_numeric($amountRaw)) {
            throw new \InvalidArgumentException('Amount must be a number');
        }
        $amount = Money::normalize($amountRaw);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero');
        }
        if ($caratRaw === '' || !is_numeric($caratRaw) || substr_count($caratRaw, '.') > 1) {
            throw new \InvalidArgumentException('Total carat must be a number');
        }
        $carat = self::normalizeCarat($caratRaw);
        if (bccomp($carat, '0.000', 3) <= 0) {
            throw new \InvalidArgumentException('Total carat must be greater than zero');
        }

        $c = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
        $c->execute([$companyId]);
        if (!$c->fetch()) {
            throw new \InvalidArgumentException('Company not found');
        }
        $shape = $pdo->prepare('SELECT id FROM stock_shapes WHERE id = ?');
        $shape->execute([$shapeId]);
        if (!$shape->fetch()) {
            throw new \InvalidArgumentException('Shape not found');
        }

        $internal = self::ensureInternalInvoice($pdo);
        $lotNo = self::nextStockLotNo($pdo, $internal['invoice_id']);
        $itemNotes = $notes !== '' ? 'Stock — ' . $notes : 'Stock';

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
                $internal['invoice_id'],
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
                'INSERT INTO stocks (company_id, shape_id, amount, carat, notes, invoice_id, invoice_item_id)
                 VALUES (?,?,?,?,?,?,?)'
            );
            $ins->execute([
                $companyId,
                $shapeId,
                $amount,
                $carat,
                $notes !== '' ? $notes : null,
                $internal['invoice_id'],
                $itemId,
            ]);
            $stockId = (int) $pdo->lastInsertId();

            Db::commit();
            return [
                'id' => $stockId,
                'invoice_id' => $internal['invoice_id'],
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

        $stock = $this->find($pdo, $id);
        if ($this->isLocked($pdo, isset($stock['invoice_item_id']) ? (int) $stock['invoice_item_id'] : 0)) {
            throw new \InvalidArgumentException('This stock is already settled and cannot be edited');
        }

        $parsed = $this->parseInput($pdo, $data);
        $itemNotes = $parsed['notes'] !== '' ? 'Stock — ' . $parsed['notes'] : 'Stock';
        $itemId = (int) ($stock['invoice_item_id'] ?? 0);
        $internal = self::ensureInternalInvoice($pdo);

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
                $lotNo = self::nextStockLotNo($pdo, $internal['invoice_id']);
                $itemIns = $pdo->prepare(
                    'INSERT INTO invoice_items (
                        invoice_id, auction_lot_id, lot_no, qty, invoice_amount, start_bid,
                        company_id, certificate_number, company_price, price_currency,
                        payment_status, fulfillment_state, notes
                    ) VALUES (?,?,?,?,?,?,?,?,?,?,\'unpaid\',?,?)'
                );
                $itemIns->execute([
                    $internal['invoice_id'],
                    null,
                    $lotNo,
                    1,
                    '0.00',
                    null,
                    $parsed['company_id'],
                    null,
                    $parsed['amount'],
                    'INR',
                    LotState::BUY,
                    $itemNotes,
                ]);
                $itemId = (int) $pdo->lastInsertId();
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
                'UPDATE stocks
                 SET company_id = ?, shape_id = ?, amount = ?, carat = ?, notes = ?,
                     invoice_id = ?, invoice_item_id = ?
                 WHERE id = ?'
            )->execute([
                $parsed['company_id'],
                $parsed['shape_id'],
                $parsed['amount'],
                $parsed['carat'],
                $parsed['notes'] !== '' ? $parsed['notes'] : null,
                $internal['invoice_id'],
                $itemId,
                $id,
            ]);

            Db::commit();
            return [
                'id' => $id,
                'invoice_id' => $internal['invoice_id'],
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
        $stock = $this->find($pdo, $id);
        $itemId = (int) ($stock['invoice_item_id'] ?? 0);
        if ($this->isLocked($pdo, $itemId)) {
            throw new \InvalidArgumentException('This stock is already settled and cannot be deleted');
        }

        Db::begin();
        try {
            $pdo->prepare('DELETE FROM stocks WHERE id = ?')->execute([$id]);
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
        $stmt = $pdo->prepare('SELECT * FROM stocks WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \InvalidArgumentException('Stock not found');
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
     * @return array{company_id:int,shape_id:int,amount:string,carat:string,notes:string}
     */
    private function parseInput(PDO $pdo, array $data): array
    {
        $companyId = (int) ($data['company_id'] ?? 0);
        $shapeId = (int) ($data['shape_id'] ?? 0);
        $amountRaw = preg_replace('/[^0-9.]/', '', (string) ($data['amount'] ?? '')) ?? '';
        $caratRaw = preg_replace('/[^0-9.]/', '', (string) ($data['carat'] ?? '')) ?? '';
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($companyId <= 0) {
            throw new \InvalidArgumentException('Company is required');
        }
        if ($shapeId <= 0) {
            throw new \InvalidArgumentException('Shape is required');
        }
        if ($amountRaw === '' || !is_numeric($amountRaw)) {
            throw new \InvalidArgumentException('Amount must be a number');
        }
        $amount = Money::normalize($amountRaw);
        if (bccomp($amount, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero');
        }
        if ($caratRaw === '' || !is_numeric($caratRaw) || substr_count($caratRaw, '.') > 1) {
            throw new \InvalidArgumentException('Total carat must be a number');
        }
        $carat = self::normalizeCarat($caratRaw);
        if (bccomp($carat, '0.000', 3) <= 0) {
            throw new \InvalidArgumentException('Total carat must be greater than zero');
        }

        $c = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
        $c->execute([$companyId]);
        if (!$c->fetch()) {
            throw new \InvalidArgumentException('Company not found');
        }
        $shape = $pdo->prepare('SELECT id FROM stock_shapes WHERE id = ?');
        $shape->execute([$shapeId]);
        if (!$shape->fetch()) {
            throw new \InvalidArgumentException('Shape not found');
        }

        return [
            'company_id' => $companyId,
            'shape_id' => $shapeId,
            'amount' => $amount,
            'carat' => $carat,
            'notes' => $notes,
        ];
    }
}
