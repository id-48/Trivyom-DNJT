<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\InvoicePdfParser;
use App\Services\InvoiceService;
use App\Services\LotState;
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
        LotState::ensureColumns(Db::pdo());
        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $where = ['a.auction_no <> 0'];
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

        // Paginate by auction groups (main cards), not individual invoices
        $count = $pdo->prepare(
            "SELECT COUNT(DISTINCT a.id)
             FROM auctions a
             JOIN invoices i ON i.auction_id = a.id
             WHERE {$whereSql}"
        );
        $count->execute($params);
        $totalAuctions = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($totalAuctions / $perPage));
        $offset = ($page - 1) * $perPage;

        $auctionStmt = $pdo->prepare(
            "SELECT a.id, a.auction_no
             FROM auctions a
             JOIN invoices i ON i.auction_id = a.id
             WHERE {$whereSql}
             GROUP BY a.id, a.auction_no
             ORDER BY a.auction_no DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $auctionStmt->execute($params);
        $auctionRows = $auctionStmt->fetchAll(PDO::FETCH_ASSOC);

        $invoiceCountStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE {$whereSql}"
        );
        $invoiceCountStmt->execute($params);
        $invoiceTotal = (int) $invoiceCountStmt->fetchColumn();

        $invoices = [];
        if ($auctionRows !== []) {
            $auctionIds = array_map(static fn(array $row): int => (int) $row['id'], $auctionRows);
            $placeholders = implode(',', array_fill(0, count($auctionIds), '?'));
            $sql = "SELECT i.*, a.auction_no
                    FROM invoices i
                    JOIN auctions a ON a.id = i.auction_id
                    WHERE {$whereSql} AND a.id IN ({$placeholders})
                    ORDER BY a.auction_no DESC, i.created_at DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([...$params, ...$auctionIds]);
            $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $itemsByInvoice = [];
        if ($invoices !== []) {
            $ids = array_map(static fn(array $row): int => (int) $row['id'], $invoices);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $itemSql = "SELECT ii.*, c.name AS company_name,
                               COALESCE(al.title, al.final_title, IF(ii.auction_lot_id IS NULL, 'Gift', NULL)) AS title,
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
            'total' => $totalAuctions,
            'pages' => $pages,
            'invoice_total' => $invoiceTotal,
            'group_by' => 'auction',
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
                    'company_price' => InvoiceService::defaultCompanyPrice(),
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
        $receipts = $inv['receipts_total'];
        // Manual unpaid → paid: Settlement Amount becomes Receipts (feeds Dashboard Total receipts)
        if ($status === 'paid' && ($receipts === null || $receipts === '')) {
            $receipts = Money::normalize((string) ($inv['settlement_amount'] ?? '0'));
        }
        if ($status === 'unpaid' && ($inv['status'] ?? '') === 'paid') {
            // Revert only if receipts matched settlement (manual paid path)
            $settlement = Money::normalize((string) ($inv['settlement_amount'] ?? '0'));
            if ($receipts !== null && Money::equals((string) $receipts, $settlement)) {
                $receipts = null;
            }
        }

        $upd = $pdo->prepare('UPDATE invoices SET status = ?, balance_amount = ?, receipts_total = ? WHERE id = ?');
        $upd->execute([$status, $balance, $receipts, $id]);
        Response::json(true, [
            'id' => $id,
            'status' => $status,
            'balance_amount' => $balance,
            'receipts_total' => $receipts,
        ]);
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
        if ((string) ($inv['bidcard_no'] ?? '') === 'STOCK') {
            Response::json(false, null, 'This invoice cannot be deleted', null, 422);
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
                    COALESCE(al.title, al.final_title, IF(ii.auction_lot_id IS NULL, \'Gift\', NULL)) AS title,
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

    public function destroyItem(Request $request): void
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

        $linked = $pdo->prepare('SELECT COUNT(*) FROM settlement_items WHERE invoice_item_id = ?');
        $linked->execute([$id]);
        if ((int) $linked->fetchColumn() > 0) {
            Response::json(false, null, 'Lot is already in a settlement — cannot delete', null, 422);
            return;
        }

        $pdo->prepare('DELETE FROM invoice_items WHERE id = ?')->execute([$id]);
        Response::json(true, [
            'deleted' => true,
            'id' => $id,
            'invoice_id' => (int) $item['invoice_id'],
        ]);
    }

    public function updateItem(Request $request): void
    {
        $id = (int) $request->param('id');
        $pdo = Db::pdo();
        LotState::ensureColumns($pdo);
        $stmt = $pdo->prepare('SELECT * FROM invoice_items WHERE id = ?');
        $stmt->execute([$id]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            Response::json(false, null, 'Not found', null, 404);
            return;
        }

        $companyId = $request->has('company_id') ? $request->input('company_id') : $item['company_id'];
        $cert = $request->has('certificate_number') ? $request->input('certificate_number') : $item['certificate_number'];
        $price = $request->has('company_price') ? $request->input('company_price') : $item['company_price'];
        $payment = $request->has('payment_status') ? $request->input('payment_status') : $item['payment_status'];
        $notes = $request->has('notes') ? $request->input('notes') : $item['notes'];
        $prevFulfillment = LotState::normalize((string) ($item['fulfillment_state'] ?? LotState::ORDERED));
        $fulfillment = LotState::normalize(
            $request->has('fulfillment_state')
                ? (string) $request->input('fulfillment_state', '')
                : $prevFulfillment
        );

        $keepsAmount = in_array($fulfillment, [LotState::BUY, LotState::READY_FOR_SHIP, LotState::DISPATCHED], true);
        $prevKeepsAmount = in_array($prevFulfillment, [LotState::BUY, LotState::READY_FOR_SHIP, LotState::DISPATCHED], true);

        // Buy amount stays after Ready for ship / Dispatched. Earlier states stay at 0.
        if ($keepsAmount) {
            if ($request->has('company_price')) {
                $rawPrice = $request->input('company_price');
                $price = ($rawPrice === null || $rawPrice === '') ? '0' : $rawPrice;
            } elseif ($fulfillment === LotState::BUY && !$prevKeepsAmount) {
                $price = '0';
            }
        } else {
            $price = '0';
        }

        if ($payment !== null && $payment !== '' && !in_array($payment, ['paid', 'unpaid'], true)) {
            Response::json(false, null, 'Invalid payment status', null, 422);
            return;
        }
        if ($payment === null || $payment === '') {
            $payment = $item['payment_status'];
        }

        if (!LotState::isValid($fulfillment)) {
            Response::json(false, null, 'Invalid state', null, 422);
            return;
        }

        $carrier = $request->has('tracking_carrier')
            ? $request->input('tracking_carrier')
            : ($item['tracking_carrier'] ?? null);
        $tracking = $request->has('tracking_number')
            ? $request->input('tracking_number')
            : ($item['tracking_number'] ?? null);
        $dispatchedAt = $item['dispatched_at'] ?? null;

        if ($fulfillment === LotState::DISPATCHED) {
            $carrier = is_string($carrier) ? strtoupper(trim($carrier)) : '';
            $tracking = is_string($tracking) ? trim($tracking) : '';
            if (!in_array($carrier, ['UPS', 'USPS'], true) || $tracking === '') {
                Response::json(false, null, 'Courier and tracking number are required for Dispatched (use Delivery)', null, 422);
                return;
            }
            if (empty($item['dispatched_at']) || ($item['fulfillment_state'] ?? '') !== LotState::DISPATCHED) {
                $dispatchedAt = date('Y-m-d H:i:s');
            }
        } else {
            // Leaving dispatched clears tracking unless still dispatched
            if (($item['fulfillment_state'] ?? '') === LotState::DISPATCHED && $fulfillment !== LotState::DISPATCHED) {
                $carrier = null;
                $tracking = null;
                $dispatchedAt = null;
            } else {
                $carrier = $carrier !== null && $carrier !== '' ? strtoupper((string) $carrier) : null;
                $tracking = $tracking !== null && $tracking !== '' ? (string) $tracking : null;
            }
        }

        $paidAt = $item['paid_at'];
        if ($payment === 'paid' && $item['payment_status'] !== 'paid') {
            $paidAt = date('Y-m-d H:i:s');
        } elseif ($payment === 'unpaid') {
            $paidAt = null;
        }

        $notesValue = null;
        if ($notes !== null && $notes !== '') {
            $notesValue = (string) $notes;
        }

        $upd = $pdo->prepare(
            'UPDATE invoice_items SET company_id = ?, certificate_number = ?, company_price = ?, price_currency = ?,
             payment_status = ?, paid_at = ?, notes = ?, fulfillment_state = ?, tracking_carrier = ?, tracking_number = ?, dispatched_at = ?
             WHERE id = ?'
        );
        $upd->execute([
            $companyId !== '' && $companyId !== null ? (int) $companyId : null,
            $cert !== null && $cert !== '' ? (string) $cert : null,
            $price !== null && $price !== '' ? Money::normalize((string) $price) : null,
            'INR',
            $payment,
            $paidAt,
            $notesValue,
            $fulfillment,
            $carrier,
            $tracking,
            $dispatchedAt,
            $id,
        ]);
        Response::json(true, [
            'id' => $id,
            'fulfillment_state' => $fulfillment,
            'tracking_carrier' => $carrier,
            'tracking_number' => $tracking,
            'dispatched_at' => $dispatchedAt,
        ]);
    }

    /** Find lot by certificate / barcode value across all invoices. */
    public function findByCertificate(Request $request): void
    {
        LotState::ensureColumns(Db::pdo());
        $cert = trim((string) $request->query('certificate', ''));
        if ($cert === '') {
            Response::json(false, null, 'Certificate required', null, 422);
            return;
        }
        $sql = "SELECT ii.*, c.name AS company_name, i.bidcard_no, i.client_name, a.auction_no,
                       COALESCE(al.title, al.final_title) AS title
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                JOIN auctions a ON a.id = i.auction_id
                LEFT JOIN companies c ON c.id = ii.company_id
                LEFT JOIN auction_lots al ON al.id = ii.auction_lot_id
                WHERE ii.certificate_number = ?
                ORDER BY ii.id DESC
                LIMIT 1";
        $stmt = Db::pdo()->prepare($sql);
        $stmt->execute([$cert]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            Response::json(false, null, 'Invoice mein aesa koi lot nahi hai', null, 404);
            return;
        }
        Response::json(true, $row);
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
