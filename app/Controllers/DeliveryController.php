<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\LotState;
use PDO;

final class DeliveryController
{
    public function index(Request $request): void
    {
        Response::html(View::render('delivery/index', [
            'pageTitle' => 'Delivery',
            'activeNav' => 'delivery',
        ]));
    }

    public function list(Request $request): void
    {
        $pdo = Db::pdo();
        LotState::ensureColumns($pdo);

        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $tab = (string) $request->query('tab', 'ready');
        if (!in_array($tab, ['ready', 'dispatched', 'all'], true)) {
            $tab = 'ready';
        }
        $date = trim((string) $request->query('date', ''));

        $where = [];
        $params = [];
        if ($tab === 'ready') {
            $where[] = "ii.fulfillment_state = 'ready_for_ship'";
        } elseif ($tab === 'dispatched') {
            $where[] = "ii.fulfillment_state = 'dispatched'";
        } else {
            $where[] = "ii.fulfillment_state IN ('ready_for_ship','dispatched')";
        }
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $where[] = 'DATE(COALESCE(ii.dispatched_at, ii.updated_at)) = ?';
            $params[] = $date;
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM invoice_items ii WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT ii.*, c.name AS company_name, i.bidcard_no, i.client_name, a.auction_no,
                       COALESCE(al.title, al.final_title) AS title
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                JOIN auctions a ON a.id = i.auction_id
                LEFT JOIN companies c ON c.id = ii.company_id
                LEFT JOIN auction_lots al ON al.id = ii.auction_lot_id
                WHERE {$whereSql}
                ORDER BY COALESCE(ii.dispatched_at, ii.updated_at) DESC, ii.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $carrier = (string) ($row['tracking_carrier'] ?? '');
            $num = (string) ($row['tracking_number'] ?? '');
            $row['tracking_url'] = ($carrier !== '' && $num !== '')
                ? LotState::trackingUrl($carrier, $num)
                : null;
            $row['state_label'] = LotState::label((string) ($row['fulfillment_state'] ?? LotState::ORDERED));
        }
        unset($row);

        Response::json(true, $rows, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
            'tab' => $tab,
            'date' => $date,
            'states' => LotState::LABELS,
        ]);
    }
}
