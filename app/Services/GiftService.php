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
        if ($check && $check->fetchColumn()) {
            $done = true;
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS gifts (
              id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              auction_id INT UNSIGNED NOT NULL,
              invoice_id INT UNSIGNED NULL,
              client_name VARCHAR(190) NOT NULL,
              bidcard_no VARCHAR(40) NULL,
              company_id INT UNSIGNED NOT NULL,
              amount DECIMAL(12,2) NOT NULL,
              notes TEXT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              KEY idx_gift_company (company_id),
              KEY idx_gift_auction (auction_id),
              CONSTRAINT fk_gift_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE RESTRICT,
              CONSTRAINT fk_gift_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
              CONSTRAINT fk_gift_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }

    /**
     * @return array{id:int}
     */
    public function create(array $data): array
    {
        $pdo = Db::pdo();
        self::ensureTable($pdo);

        $auctionId = (int) ($data['auction_id'] ?? 0);
        $companyId = (int) ($data['company_id'] ?? 0);
        $clientName = trim((string) ($data['client_name'] ?? ''));
        $bidcard = trim((string) ($data['bidcard_no'] ?? ''));
        $invoiceId = isset($data['invoice_id']) && $data['invoice_id'] !== '' && $data['invoice_id'] !== null
            ? (int) $data['invoice_id']
            : null;
        $amountRaw = preg_replace('/[^0-9.]/', '', (string) ($data['amount'] ?? '')) ?? '';
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($auctionId <= 0) {
            throw new \InvalidArgumentException('Auction is required');
        }
        if ($companyId <= 0) {
            throw new \InvalidArgumentException('Company is required');
        }
        if ($clientName === '') {
            throw new \InvalidArgumentException('Client is required');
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

        if ($invoiceId !== null) {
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
        }

        $ins = $pdo->prepare(
            'INSERT INTO gifts (auction_id, invoice_id, client_name, bidcard_no, company_id, amount, notes)
             VALUES (?,?,?,?,?,?,?)'
        );
        $ins->execute([
            $auctionId,
            $invoiceId,
            $clientName,
            $bidcard !== '' ? $bidcard : null,
            $companyId,
            $amount,
            $notes !== '' ? $notes : null,
        ]);

        return ['id' => (int) $pdo->lastInsertId()];
    }
}
