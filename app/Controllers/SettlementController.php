<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Money;
use App\Services\SettlementService;
use PDO;

final class SettlementController
{
    public function index(Request $request): void
    {
        Response::html(View::render('settlements/index', [
            'pageTitle' => 'Settlement',
            'activeNav' => 'settlements',
        ]));
    }

    public function companies(Request $request): void
    {
        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));
        $where = '';
        $params = [];
        if ($q !== '') {
            $where = 'WHERE c.name LIKE ?';
            $params[] = '%' . $q . '%';
        }

        $pdo = Db::pdo();
        $count = $pdo->prepare("SELECT COUNT(*) FROM companies c {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT c.id, c.name,
                  COALESCE(SUM(ii.company_price), 0) AS total_amount,
                  COALESCE(SUM(CASE WHEN ii.payment_status = 'paid' THEN ii.company_price ELSE 0 END), 0) AS paid_amount,
                  COALESCE(SUM(CASE WHEN ii.payment_status = 'unpaid' THEN ii.company_price ELSE 0 END), 0) AS pending_amount
                FROM companies c
                LEFT JOIN invoice_items ii ON ii.company_id = c.id
                {$where}
                GROUP BY c.id, c.name
                ORDER BY c.name ASC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['total_amount'] = Money::normalize((string) $row['total_amount']);
            $row['paid_amount'] = Money::normalize((string) $row['paid_amount']);
            $row['pending_amount'] = Money::normalize((string) $row['pending_amount']);
        }
        unset($row);

        Response::json(true, $rows, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    public function bills(Request $request): void
    {
        $companyId = (int) $request->param('id');
        $sql = "SELECT DISTINCT i.id, i.bidcard_no, i.client_name, a.auction_no
                FROM invoices i
                JOIN auctions a ON a.id = i.auction_id
                JOIN invoice_items ii ON ii.invoice_id = i.id
                WHERE ii.company_id = ? AND ii.payment_status = 'unpaid'
                ORDER BY i.created_at DESC";
        $stmt = Db::pdo()->prepare($sql);
        $stmt->execute([$companyId]);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function items(Request $request): void
    {
        $companyId = (int) $request->param('id');
        $invoiceId = (int) $request->query('invoice_id', '0');
        if ($invoiceId <= 0) {
            Response::json(false, null, 'invoice_id required', null, 422);
            return;
        }
        $sql = "SELECT ii.id, ii.lot_no, ii.company_price,
                       COALESCE(al.title, al.final_title, CONCAT('Lot ', ii.lot_no)) AS title
                FROM invoice_items ii
                LEFT JOIN auction_lots al ON al.id = ii.auction_lot_id
                WHERE ii.company_id = ? AND ii.invoice_id = ? AND ii.payment_status = 'unpaid'
                ORDER BY ii.lot_no ASC";
        $stmt = Db::pdo()->prepare($sql);
        $stmt->execute([$companyId, $invoiceId]);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function store(Request $request): void
    {
        $companyId = (int) $request->input('company_id', 0);
        $invoiceId = (int) $request->input('invoice_id', 0);
        $itemIds = $request->input('item_ids', []);
        if (!is_array($itemIds)) {
            $itemIds = [];
        }
        try {
            $result = (new SettlementService())->settle($companyId, $invoiceId, $itemIds);
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }
}
