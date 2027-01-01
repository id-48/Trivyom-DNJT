<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\GiftService;
use App\Services\Money;
use PDO;

final class GiftController
{
    public function index(Request $request): void
    {
        Response::html(View::render('gifts/index', [
            'pageTitle' => 'Gift/Stock',
            'activeNav' => 'gifts',
        ]));
    }

    public function list(Request $request): void
    {
        $pdo = Db::pdo();
        GiftService::ensureTable($pdo);

        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));

        $where = '1=1';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (g.client_name LIKE ? OR g.bidcard_no LIKE ? OR c.name LIKE ? OR CAST(a.auction_no AS CHAR) LIKE ? OR COALESCE(g.notes, \'\') LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like, $like, $like];
        }

        $count = $pdo->prepare("SELECT COUNT(*) FROM gifts g
            JOIN auctions a ON a.id = g.auction_id
            JOIN companies c ON c.id = g.company_id
            WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT g.*, a.auction_no, c.name AS company_name,
                       COALESCE(ii.payment_status, 'unpaid') AS payment_status
                FROM gifts g
                JOIN auctions a ON a.id = g.auction_id
                JOIN companies c ON c.id = g.company_id
                LEFT JOIN invoice_items ii ON ii.id = g.invoice_item_id
                WHERE {$where}
                ORDER BY g.created_at DESC, g.id DESC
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
            $result = (new GiftService())->create([
                'auction_id' => $request->input('auction_id'),
                'invoice_id' => $request->input('invoice_id'),
                'client_name' => $request->input('client_name'),
                'bidcard_no' => $request->input('bidcard_no'),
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

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        try {
            $result = (new GiftService())->update($id, [
                'auction_id' => $request->input('auction_id'),
                'invoice_id' => $request->input('invoice_id'),
                'client_name' => $request->input('client_name'),
                'bidcard_no' => $request->input('bidcard_no'),
                'company_id' => $request->input('company_id'),
                'amount' => $request->input('amount'),
                'notes' => $request->input('notes'),
            ]);
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Gift not found' ? 404 : 422;
            Response::json(false, null, $e->getMessage(), null, $status);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }

    public function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        try {
            (new GiftService())->delete($id);
            Response::json(true, ['deleted' => true, 'id' => $id]);
        } catch (\InvalidArgumentException $e) {
            $status = $e->getMessage() === 'Gift not found' ? 404 : 422;
            Response::json(false, null, $e->getMessage(), null, $status);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }

    /** Clients (invoices) for an auction — used by Add Gift dialog */
    public function clients(Request $request): void
    {
        $auctionId = $request->intQuery('auction_id', 0);
        if ($auctionId <= 0) {
            Response::json(false, null, 'auction_id is required', null, 422);
            return;
        }
        $q = trim((string) $request->query('q', ''));
        $params = [$auctionId];
        $where = 'auction_id = ?';
        if ($q !== '') {
            $where .= ' AND (client_name LIKE ? OR bidcard_no LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
        }
        $stmt = Db::pdo()->prepare(
            "SELECT id, client_name, bidcard_no
             FROM invoices
             WHERE {$where}
             ORDER BY client_name ASC
             LIMIT 50"
        );
        $stmt->execute($params);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
