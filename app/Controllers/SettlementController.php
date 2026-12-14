<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\GiftService;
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
        GiftService::ensureTable($pdo);

        $count = $pdo->prepare("SELECT COUNT(*) FROM companies c {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        // Totals = invoice lot company_price + gifts for that company
        $sql = "SELECT c.id, c.name,
                  COALESCE(lot.total_amount, 0) + COALESCE(gift.gift_total, 0) AS total_amount,
                  COALESCE(lot.paid_amount, 0) AS paid_amount,
                  COALESCE(lot.pending_amount, 0) + COALESCE(gift.gift_total, 0) AS pending_amount,
                  COALESCE(gift.gift_total, 0) AS gift_amount
                FROM companies c
                LEFT JOIN (
                  SELECT company_id,
                         COALESCE(SUM(company_price), 0) AS total_amount,
                         COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN company_price ELSE 0 END), 0) AS paid_amount,
                         COALESCE(SUM(CASE WHEN payment_status = 'unpaid' THEN company_price ELSE 0 END), 0) AS pending_amount
                  FROM invoice_items
                  GROUP BY company_id
                ) lot ON lot.company_id = c.id
                LEFT JOIN (
                  SELECT company_id, COALESCE(SUM(amount), 0) AS gift_total
                  FROM gifts
                  WHERE invoice_item_id IS NULL
                  GROUP BY company_id
                ) gift ON gift.company_id = c.id
                {$where}
                ORDER BY c.name ASC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['total_amount'] = Money::normalize((string) $row['total_amount']);
            $row['paid_amount'] = Money::normalize((string) $row['paid_amount']);
            $row['pending_amount'] = Money::normalize((string) $row['pending_amount']);
            $row['gift_amount'] = Money::normalize((string) $row['gift_amount']);
        }
        unset($row);

        Response::json(true, $rows, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    /** Unpaid lots for a company — search by lot, title, auction */
    public function items(Request $request): void
    {
        $companyId = (int) $request->param('id');
        $q = trim((string) $request->query('q', ''));
        GiftService::ensureTable(Db::pdo());

        $where = 'ii.company_id = ? AND ii.payment_status = \'unpaid\'';
        $params = [$companyId];
        if ($q !== '') {
            $where .= ' AND (
                CAST(ii.lot_no AS CHAR) LIKE ?
                OR COALESCE(al.title, al.final_title, \'\') LIKE ?
                OR CAST(a.auction_no AS CHAR) LIKE ?
                OR COALESCE(i.bidcard_no, \'\') LIKE ?
            )';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT ii.id, ii.lot_no, ii.company_price, ii.invoice_id, i.bidcard_no, a.auction_no,
                       COALESCE(al.title, al.final_title, IF(ii.auction_lot_id IS NULL, 'Gift', NULL), CONCAT('Lot ', ii.lot_no)) AS title
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                JOIN auctions a ON a.id = i.auction_id
                LEFT JOIN auction_lots al ON al.id = ii.auction_lot_id
                WHERE {$where}
                ORDER BY ii.lot_no ASC";
        $stmt = Db::pdo()->prepare($sql);
        $stmt->execute($params);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function store(Request $request): void
    {
        $companyId = (int) $request->input('company_id', 0);
        $billNo = (string) $request->input('bill_no', '');
        $itemIds = $request->input('item_ids', []);
        if (!is_array($itemIds)) {
            $itemIds = [];
        }
        try {
            $result = (new SettlementService())->settle($companyId, $itemIds, $billNo);
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }
}
