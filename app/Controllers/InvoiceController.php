<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\InvoicePdfParser;
use App\Services\InvoiceService;
use App\Services\Money;
use PDO;

final class InvoiceController
{
    public function index(Request $request): void
    {
        Response::html(View::render('invoices/index', [
            'pageTitle' => 'Invoice',
            'activeNav' => 'invoices',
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
        $status = trim((string) $request->query('status', ''));

        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(i.client_name LIKE ? OR i.bidcard_no LIKE ? OR CAST(a.auction_no AS CHAR) LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (in_array($status, ['paid', 'unpaid'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }
        $whereSql = implode(' AND ', $where);
        $pdo = Db::pdo();
        $count = $pdo->prepare("SELECT COUNT(*) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE {$whereSql}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT i.*, a.auction_no
                FROM invoices i
                JOIN auctions a ON a.id = i.auction_id
                WHERE {$whereSql}
                ORDER BY i.created_at DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $itemsByInvoice = [];
        if ($invoices !== []) {
            $ids = array_map(static fn(array $row): int => (int) $row['id'], $invoices);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $itemSql = "SELECT ii.*, c.name AS company_name,
                               COALESCE(al.title, al.final_title) AS title,
                               COALESCE(al.description, '') AS description
                        FROM invoice_items ii
                        LEFT JOIN companies c ON c.id = ii.company_id
                        LEFT JOIN auction_lots al ON al.id = ii.auction_lot_id
                        WHERE ii.invoice_id IN ({$placeholders})
                        ORDER BY ii.lot_no ASC";
            $itemStmt = $pdo->prepare($itemSql);
            $itemStmt->execute($ids);
            foreach ($itemStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $itemsByInvoice[(int) $item['invoice_id']][] = $item;
            }
        }

        foreach ($invoices as &$inv) {
            $inv['items'] = $itemsByInvoice[(int) $inv['id']] ?? [];
        }
        unset($inv);

        Response::json(true, $invoices, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    public function parse(Request $request): void
    {
        $auctionId = (int) $request->input('auction_id', 0);
        $file = $request->file('pdf');
        if ($auctionId <= 0 || $file === null) {
            Response::json(false, null, 'Auction and PDF are required', null, 422);
            return;
        }
        $auction = Db::pdo()->prepare('SELECT * FROM auctions WHERE id = ?');
        $auction->execute([$auctionId]);
        $auctionRow = $auction->fetch(PDO::FETCH_ASSOC);
        if (!$auctionRow) {
            Response::json(false, null, 'Auction not found', null, 404);
            return;
        }

        $tmpKeep = sys_get_temp_dir() . '/inv_' . bin2hex(random_bytes(8)) . '.pdf';
        if (!move_uploaded_file((string) $file['tmp_name'], $tmpKeep) && !copy((string) $file['tmp_name'], $tmpKeep)) {
            Response::json(false, null, 'Could not read upload', null, 500);
            return;
        }
        try {
            $parsed = (new InvoicePdfParser())->parse($tmpKeep);
            $service = new InvoiceService();
            $warnings = $service->previewWarnings($parsed, $auctionRow);

            $lotStmt = Db::pdo()->prepare(
                'SELECT id, lot_no, title, final_title, start_bid, company_id, certificate_number, price_base
                 FROM auction_lots WHERE auction_id = ? AND lot_no = ?'
            );
            $companyStmt = Db::pdo()->prepare('SELECT id, name FROM companies WHERE id = ?');
            $previewLots = [];
            foreach ($parsed['lots'] as $lot) {
                $lotStmt->execute([$auctionId, $lot['lot_no']]);
                $dbLot = $lotStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                $companyName = null;
                if ($dbLot && $dbLot['company_id']) {
                    $companyStmt->execute([(int) $dbLot['company_id']]);
                    $c = $companyStmt->fetch(PDO::FETCH_ASSOC);
                    $companyName = $c['name'] ?? null;
                }
                $previewLots[] = [
                    'lot_no' => $lot['lot_no'],
                    'invoice_amount' => $lot['invoice_amount'],
                    'qty' => $lot['qty'],
                    'title' => $dbLot['title'] ?? $dbLot['final_title'] ?? null,
                    'start_bid' => $dbLot['start_bid'] ?? null,
                    'company_id' => $dbLot['company_id'] ?? null,
                    'company_name' => $companyName,
                    'found' => $dbLot !== null,
                    'company_price' => InvoiceService::defaultCompanyPrice($dbLot),
                ];
            }
            $parsed['lots_preview'] = $previewLots;
            $parsed['warnings'] = $warnings;
            $parsed['tmp_token'] = basename($tmpKeep);
            // Keep temp file for subsequent save via session map
            $_SESSION['invoice_tmp'][$parsed['tmp_token']] = $tmpKeep;
            Response::json(true, $parsed);
        } catch (\Throwable $e) {
            @unlink($tmpKeep);
            Response::json(false, null, $e->getMessage(), null, 422);
        }
    }

    public function store(Request $request): void
    {
        $auctionId = (int) $request->input('auction_id', 0);
        $file = $request->file('pdf');
        $tmpToken = (string) $request->input('tmp_token', '');
        $client = [
            'bidcard_no' => $request->input('bidcard_no'),
            'client_name' => $request->input('client_name'),
            'client_email' => $request->input('client_email'),
            'client_phone' => $request->input('client_phone'),
            'client_address' => $request->input('client_address'),
        ];

        try {
            $path = null;
            $uploadMeta = $file;
            if ($file === null && $tmpToken !== '' && isset($_SESSION['invoice_tmp'][$tmpToken])) {
                $path = $_SESSION['invoice_tmp'][$tmpToken];
                $uploadMeta = [
                    'name' => (string) $request->input('pdf_name', 'invoice.pdf'),
                    'tmp_name' => $path,
                    'error' => UPLOAD_ERR_OK,
                    'size' => is_file($path) ? filesize($path) : 0,
                ];
            }
            if ($auctionId <= 0 || $uploadMeta === null) {
                Response::json(false, null, 'Auction and PDF are required', null, 422);
                return;
            }

            $parsePath = (string) $uploadMeta['tmp_name'];
            $parsed = (new InvoicePdfParser())->parse($parsePath);
            // Override client fields for save
            $result = (new InvoiceService())->save($auctionId, $uploadMeta, $parsed, $client);
            if ($tmpToken !== '' && isset($_SESSION['invoice_tmp'][$tmpToken])) {
                unset($_SESSION['invoice_tmp'][$tmpToken]);
            }
            Response::json(true, $result);
        } catch (\InvalidArgumentException $e) {
            Response::json(false, null, $e->getMessage(), null, 422);
        } catch (\Throwable $e) {
            Response::json(false, null, $e->getMessage(), null, 500);
        }
    }

    public function updateStatus(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = (string) $request->input('status', '');
        if (!in_array($status, ['paid', 'unpaid'], true)) {
            Response::json(false, null, 'Invalid status', null, 422);
            return;
        }
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT * FROM invoices WHERE id = ?');
        $stmt->execute([$id]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            Response::json(false, null, 'Not found', null, 404);
            return;
        }
        $balance = $status === 'paid' ? '0.00' : Money::normalize((string) $inv['settlement_amount']);
        $upd = $pdo->prepare('UPDATE invoices SET status = ?, balance_amount = ? WHERE id = ?');
        $upd->execute([$status, $balance, $id]);
        Response::json(true, ['id' => $id, 'status' => $status, 'balance_amount' => $balance]);
    }

    public function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT * FROM invoices WHERE id = ?');
        $stmt->execute([$id]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            Response::json(false, null, 'Not found', null, 404);
            return;
        }
        $pdo->prepare('DELETE FROM invoices WHERE id = ?')->execute([$id]);
        $path = storage_path('Invoices/' . $inv['pdf_path']);
        if (is_file($path)) {
            @unlink($path);
        }
        Response::json(true, ['deleted' => true]);
    }

    public function items(Request $request): void
    {
        $id = (int) $request->param('id');
        $pdo = Db::pdo();
        $inv = $pdo->prepare('SELECT i.*, a.auction_no FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE i.id = ?');
        $inv->execute([$id]);
        $invoice = $inv->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) {
            Response::json(false, null, 'Not found', null, 404);
            return;
        }
        $stmt = $pdo->prepare(
            'SELECT ii.*, c.name AS company_name,
                    COALESCE(al.title, al.final_title) AS title,
                    COALESCE(al.description, \'\') AS description
             FROM invoice_items ii
             LEFT JOIN companies c ON c.id = ii.company_id
             LEFT JOIN auction_lots al ON al.id = ii.auction_lot_id
             WHERE ii.invoice_id = ?
             ORDER BY ii.lot_no ASC'
        );
        $stmt->execute([$id]);
        Response::json(true, [
            'invoice' => $invoice,
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function updateItem(Request $request): void
    {
        $id = (int) $request->param('id');
        $pdo = Db::pdo();
        $stmt = $pdo->prepare('SELECT * FROM invoice_items WHERE id = ?');
        $stmt->execute([$id]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            Response::json(false, null, 'Not found', null, 404);
            return;
        }

        $companyId = $request->input('company_id', $item['company_id']);
        $cert = $request->input('certificate_number', $item['certificate_number']);
        $price = $request->input('company_price', $item['company_price']);
        $payment = $request->input('payment_status', $item['payment_status']);
        $notes = $request->input('notes', $item['notes']);

        if ($payment !== null && !in_array($payment, ['paid', 'unpaid'], true)) {
            Response::json(false, null, 'Invalid payment status', null, 422);
            return;
        }

        $paidAt = $item['paid_at'];
        if ($payment === 'paid' && $item['payment_status'] !== 'paid') {
            $paidAt = date('Y-m-d H:i:s');
        } elseif ($payment === 'unpaid') {
            $paidAt = null;
        }

        $upd = $pdo->prepare(
            'UPDATE invoice_items SET company_id = ?, certificate_number = ?, company_price = ?, price_currency = ?, payment_status = ?, paid_at = ?, notes = ? WHERE id = ?'
        );
        $upd->execute([
            $companyId !== '' && $companyId !== null ? (int) $companyId : null,
            $cert !== '' ? (string) $cert : null,
            $price !== null && $price !== '' ? Money::normalize((string) $price) : null,
            'INR',
            $payment,
            $paidAt,
            $notes !== '' ? (string) $notes : null,
            $id,
        ]);
        Response::json(true, ['id' => $id]);
    }

    public function pdf(Request $request): void
    {
        $id = (int) $request->param('id');
        $stmt = Db::pdo()->prepare('SELECT * FROM invoices WHERE id = ?');
        $stmt->execute([$id]);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            http_response_code(404);
            echo 'Not found';
            return;
        }
        Response::file(storage_path('Invoices/' . $inv['pdf_path']), (string) $inv['pdf_name'], 'application/pdf');
    }
}
