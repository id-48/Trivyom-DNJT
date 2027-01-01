<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\AuctionImportService;
use PDO;

final class AuctionController
{
    public function index(Request $request): void
    {
        Response::html(View::render('auctions/index', [
            'pageTitle' => 'Auction',
            'activeNav' => 'auctions',
        ]));
    }

    public function list(Request $request): void
    {
        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));
        $where = 'WHERE auction_no <> 0';
        $params = [];
        if ($q !== '') {
            $where .= ' AND (CAST(auction_no AS CHAR) LIKE ? OR file_name LIKE ?)';
            $like = '%' . $q . '%';
            $params = [$like, $like];
        }
        $pdo = Db::pdo();
        $count = $pdo->prepare("SELECT COUNT(*) FROM auctions {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        $stmt = $pdo->prepare("SELECT * FROM auctions {$where} ORDER BY auction_no DESC, id DESC LIMIT {$perPage} OFFSET {$offset}");
        $stmt->execute($params);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC), null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    public function options(Request $request): void
    {
        $q = trim((string) $request->query('q', ''));
        $params = [];
        $where = 'WHERE auction_no <> 0';
        if ($q !== '') {
            $where .= ' AND CAST(auction_no AS CHAR) LIKE ?';
            $params[] = '%' . $q . '%';
        }
        $stmt = Db::pdo()->prepare(
            "SELECT id, auction_no, total_lots FROM auctions {$where} ORDER BY auction_no DESC LIMIT 50"
        );
        $stmt->execute($params);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function store(Request $request): void
    {
        $auctionNoRaw = preg_replace('/\D+/', '', (string) $request->input('auction_no', '')) ?? '';
        if ($auctionNoRaw === '') {
            Response::json(false, null, 'Auction No is required (digits only)', null, 422);
            return;
        }
        if ((int) $auctionNoRaw === 0) {
            Response::json(false, null, 'Auction No is reserved', null, 422);
            return;
        }
        $file = $request->file('file');
        if ($file === null) {
            Response::json(false, null, 'XLSX file is required', null, 422);
            return;
        }
        try {
            $result = (new AuctionImportService())->import((int) $auctionNoRaw, $file);
            $msg = sprintf(
                'Imported %s lots · %d companies (%d new)',
                number_format($result['total_lots']),
                $result['companies_total'],
                $result['companies_new']
            );
            Response::json(true, array_merge($result, ['message' => $msg]));
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, 'Import failed: ' . $e->getMessage(), null, 500);
        }
    }

    public function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT * FROM auctions WHERE id = ?');
        $stmt->execute([$id]);
        $auction = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$auction) {
            Response::json(false, null, 'Auction not found', null, 404);
            return;
        }
        $c = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE auction_id = ?');
        $c->execute([$id]);
        $invCount = (int) $c->fetchColumn();
        if ((int) ($auction['auction_no'] ?? -1) === 0) {
            Response::json(false, null, 'This auction cannot be deleted', null, 422);
            return;
        }
        if ($invCount > 0) {
            Response::json(false, null, $invCount . ' invoices are linked to this auction', null, 422);
            return;
        }
        $pdo->prepare('DELETE FROM auctions WHERE id = ?')->execute([$id]);
        $path = storage_path('Data/' . $auction['file_path']);
        if (is_file($path)) {
            @unlink($path);
        }
        Response::json(true, ['deleted' => true]);
    }

    public function downloadFile(Request $request): void
    {
        $id = (int) $request->param('id');
        $stmt = Db::pdo()->prepare('SELECT * FROM auctions WHERE id = ?');
        $stmt->execute([$id]);
        $auction = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$auction) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        $stored = (string) $auction['file_path'];
        $ext = strtolower(pathinfo($stored, PATHINFO_EXTENSION));
        $mime = $ext === 'csv'
            ? 'text/csv'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        Response::file(
            storage_path('Data/' . $stored),
            (string) $auction['file_name'],
            $mime
        );
    }
}
