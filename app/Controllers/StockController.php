<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Services\Money;
use App\Services\StockService;
use PDO;

final class StockController
{
    public function list(Request $request): void
    {
        $pdo = Db::pdo();
        StockService::ensureTable($pdo);

        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));

        $where = '1=1';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR COALESCE(s.notes, \'\') LIKE ? OR CAST(s.amount AS CHAR) LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like];
        }

        $count = $pdo->prepare(
            "SELECT COUNT(*) FROM stocks s
             JOIN companies c ON c.id = s.company_id
             WHERE {$where}"
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT s.*, c.name AS company_name,
                       COALESCE(ii.payment_status, 'unpaid') AS payment_status
                FROM stocks s
                JOIN companies c ON c.id = s.company_id
                LEFT JOIN invoice_items ii ON ii.id = s.invoice_item_id
                WHERE {$where}
                ORDER BY s.created_at DESC, s.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['amount'] = Money::normalize((string) $row['amount']);
        }
        unset($row);

        Response::json(true, $rows, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $result = (new StockService())->create([
                'company_id' => $request->input('company_id'),
                'amount' => $request->input('amount'),
                'notes' => $request->input('notes'),
            ]);
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }
}
