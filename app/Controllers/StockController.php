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
        $shapeId = $request->intQuery('shape_id', 0);

        $where = '1=1';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR COALESCE(sh.name, \'\') LIKE ? OR COALESCE(s.notes, \'\') LIKE ? OR CAST(s.amount AS CHAR) LIKE ? OR CAST(s.carat AS CHAR) LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like, $like, $like];
        }
        if ($shapeId > 0) {
            $where .= ' AND s.shape_id = ?';
            $params[] = $shapeId;
        }

        $count = $pdo->prepare(
            "SELECT COUNT(*) FROM stocks s
             JOIN companies c ON c.id = s.company_id
             LEFT JOIN stock_shapes sh ON sh.id = s.shape_id
             WHERE {$where}"
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT s.*, c.name AS company_name, sh.name AS shape_name,
                       COALESCE(ii.payment_status, 'unpaid') AS payment_status
                FROM stocks s
                JOIN companies c ON c.id = s.company_id
                LEFT JOIN stock_shapes sh ON sh.id = s.shape_id
                LEFT JOIN invoice_items ii ON ii.id = s.invoice_item_id
                WHERE {$where}
                ORDER BY s.created_at DESC, s.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['amount'] = Money::normalize((string) $row['amount']);
            $row['carat'] = StockService::normalizeCarat((string) ($row['carat'] ?? '0'));
        }
        unset($row);

        $totalCarat = StockService::normalizeCarat((string) $pdo->query('SELECT COALESCE(SUM(carat), 0) FROM stocks')->fetchColumn());
        $meta = [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
            'total_carat' => $totalCarat,
        ];
        if ($shapeId > 0) {
            $shapeStmt = $pdo->prepare('SELECT id, name FROM stock_shapes WHERE id = ?');
            $shapeStmt->execute([$shapeId]);
            $shape = $shapeStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $caratStmt = $pdo->prepare('SELECT COALESCE(SUM(carat), 0) FROM stocks WHERE shape_id = ?');
            $caratStmt->execute([$shapeId]);
            $meta['shape_id'] = $shapeId;
            $meta['shape_name'] = $shape ? (string) $shape['name'] : '';
            $meta['shape_carat'] = StockService::normalizeCarat((string) $caratStmt->fetchColumn());
        }

        Response::json(true, $rows, null, $meta);
    }

    public function shapes(Request $request): void
    {
        $q = trim((string) $request->query('q', ''));
        Response::json(true, (new StockService())->shapes($q !== '' ? $q : null));
    }

    public function storeShape(Request $request): void
    {
        try {
            $result = (new StockService())->createShape((string) $request->input('name', ''));
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }

    public function store(Request $request): void
    {
        try {
            $result = (new StockService())->create([
                'company_id' => $request->input('company_id'),
                'shape_id' => $request->input('shape_id'),
                'amount' => $request->input('amount'),
                'carat' => $request->input('carat'),
                'notes' => $request->input('notes'),
            ]);
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        try {
            $result = (new StockService())->update($id, [
                'company_id' => $request->input('company_id'),
                'shape_id' => $request->input('shape_id'),
                'amount' => $request->input('amount'),
                'carat' => $request->input('carat'),
                'notes' => $request->input('notes'),
            ]);
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Stock not found' ? 404 : 422;
            Response::json(false, null, $e->getMessage(), null, $status);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }

    public function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        try {
            (new StockService())->delete($id);
            Response::json(true, ['deleted' => true, 'id' => $id]);
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Stock not found' ? 404 : 422;
            Response::json(false, null, $e->getMessage(), null, $status);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }
}
