<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\ExpenseService;
use App\Services\GiftService;
use App\Services\StockService;
use App\Services\Money;
use Throwable;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class DashboardController
{
    public function index(Request $request): void
    {
        Response::html(View::render('dashboard', [
            'pageTitle' => 'Dashboard',
            'activeNav' => 'dashboard',
            'stats' => $this->computeStats(Db::pdo(), null, null),
        ]));
    }

    public function stats(Request $request): void
    {
        [$from, $to] = $this->resolveRange($request);
        Response::json(true, $this->computeStats(Db::pdo(), $from, $to), null, [
            'from' => $from,
            'to' => $to,
            'preset' => (string) $request->query('preset', 'all'),
        ]);
    }

    public function receipts(Request $request): void
    {
        Response::html(View::render('receipts/index', [
            'pageTitle' => 'Total receipts',
            'activeNav' => 'dashboard',
        ]));
    }

    /** Paid invoices that make up Dashboard Total receipts. */
    public function receiptsList(Request $request): void
    {
        [$from, $to] = $this->resolveRange($request);
        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));

        $pdo = Db::pdo();
        $invDate = $this->invoiceDateSql('i');
        $where = ["i.status = 'paid'", 'a.auction_no <> 0'];
        $params = [];
        if ($from !== null && $to !== null) {
            $where[] = "{$invDate} BETWEEN ? AND ?";
            $params[] = $from;
            $params[] = $to;
        }
        if ($q !== '') {
            $where[] = '(i.client_name LIKE ? OR i.bidcard_no LIKE ? OR CAST(a.auction_no AS CHAR) LIKE ? OR COALESCE(i.hibid_invoice_no, \'\') LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*), COALESCE(SUM(i.receipts_total), 0)
             FROM invoices i
             JOIN auctions a ON a.id = i.auction_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $countRow = $countStmt->fetch(PDO::FETCH_NUM) ?: [0, 0];
        $total = (int) $countRow[0];
        $receiptsTotal = Money::normalize((string) $countRow[1]);
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT i.id, i.client_name, i.bidcard_no, i.hibid_invoice_no,
                       i.auction_date, i.lot_total, i.buyers_premium_total, i.charges_total,
                       i.receipts_total, i.surcharge_total, i.customer_balance, i.status,
                       a.auction_no,
                       {$invDate} AS invoice_date
                FROM invoices i
                JOIN auctions a ON a.id = i.auction_id
                WHERE {$whereSql}
                ORDER BY {$invDate} DESC, a.auction_no DESC, i.id DESC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            foreach (['lot_total', 'buyers_premium_total', 'charges_total', 'receipts_total', 'surcharge_total', 'customer_balance'] as $moneyKey) {
                $row[$moneyKey] = $row[$moneyKey] === null || $row[$moneyKey] === ''
                    ? null
                    : Money::normalize((string) $row[$moneyKey]);
            }
        }
        unset($row);

        Response::json(true, $rows, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
            'receipts_total' => $receiptsTotal,
            'from' => $from,
            'to' => $to,
            'preset' => (string) $request->query('preset', 'all'),
        ]);
    }

    /**
     * @return array{0:?string,1:?string}
     */
    private function resolveRange(Request $request): array
    {
        $preset = (string) $request->query('preset', 'all');
        $fromQ = trim((string) $request->query('from', ''));
        $toQ = trim((string) $request->query('to', ''));

        $tz = new DateTimeZone('Asia/Kolkata');
        $today = new DateTimeImmutable('now', $tz);
        $todayStr = $today->format('Y-m-d');

        $yesterday = $today->sub(new DateInterval('P1D'))->format('Y-m-d');

        return match ($preset) {
            'today' => [$todayStr, $todayStr],
            'yesterday' => [$yesterday, $yesterday],
            'last7' => [$today->sub(new DateInterval('P6D'))->format('Y-m-d'), $todayStr],
            'last30' => [$today->sub(new DateInterval('P29D'))->format('Y-m-d'), $todayStr],
            'custom' => $this->normalizeCustom($fromQ, $toQ),
            default => (
                $fromQ !== '' || $toQ !== ''
                    ? $this->normalizeCustom($fromQ, $toQ)
                    : [null, null]
            ),
        };
    }

    /**
     * @return array{0:?string,1:?string}
     */
    private function normalizeCustom(string $from, string $to): array
    {
        $fromOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1;
        $toOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1;
        if (!$fromOk && !$toOk) {
            return [null, null];
        }
        if ($fromOk && !$toOk) {
            return [$from, $from];
        }
        if (!$fromOk && $toOk) {
            return [$to, $to];
        }
        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    /** Invoice date from PDF (auction_date), fallback upload day. */
    private function invoiceDateSql(string $alias = 'i'): string
    {
        return "COALESCE({$alias}.auction_date, DATE({$alias}.created_at))";
    }

    /**
     * @return array<string, mixed>
     */
    private function computeStats(PDO $pdo, ?string $from, ?string $to): array
    {
        GiftService::ensureTable($pdo);
        StockService::ensureTable($pdo);
        $invDate = $this->invoiceDateSql('i');
        $filtered = $from !== null && $to !== null;
        $notStock = 'NOT EXISTS (SELECT 1 FROM stocks s WHERE s.invoice_item_id = ii.id)';

        if ($filtered) {
            $auctionsSql = "SELECT COUNT(DISTINCT a.id)
                FROM auctions a
                JOIN invoices i ON i.auction_id = a.id
                WHERE a.auction_no <> 0 AND {$invDate} BETWEEN ? AND ?";
            $companiesSql = "SELECT COUNT(DISTINCT c.id)
                FROM companies c
                JOIN invoice_items ii ON ii.company_id = c.id
                JOIN invoices i ON i.id = ii.invoice_id
                JOIN auctions a ON a.id = i.auction_id
                WHERE a.auction_no <> 0 AND {$invDate} BETWEEN ? AND ?";
            $rangeParams = [$from, $to];
        } else {
            $auctionsSql = 'SELECT COUNT(*) FROM auctions WHERE auction_no <> 0';
            $companiesSql = 'SELECT COUNT(*) FROM companies';
            $rangeParams = [];
        }

        $stmtA = $pdo->prepare($auctionsSql);
        $stmtA->execute($rangeParams);
        $auctions = (int) $stmtA->fetchColumn();

        $stmtC = $pdo->prepare($companiesSql);
        $stmtC->execute($rangeParams);
        $companies = (int) $stmtC->fetchColumn();

        if ($filtered) {
            $unpaidSql = "SELECT COUNT(*) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE i.status = 'unpaid' AND a.auction_no <> 0 AND {$invDate} BETWEEN ? AND ?";
            $unpaidParams = $rangeParams;
            $receiptsSql = "SELECT COALESCE(SUM(i.receipts_total), 0) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE i.status = 'paid' AND a.auction_no <> 0 AND {$invDate} BETWEEN ? AND ?";
            $surchargeSql = "SELECT COALESCE(SUM(i.surcharge_total), 0) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE a.auction_no <> 0 AND {$invDate} BETWEEN ? AND ?";
            $pendingSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'unpaid' AND i.status = 'paid'
                  AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')
                  AND {$notStock} AND {$invDate} BETWEEN ? AND ?";
            $paidSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'paid' AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')
                  AND {$notStock} AND {$invDate} BETWEEN ? AND ?";
            $giftSql = "SELECT COALESCE(SUM(g.amount), 0)
                FROM gifts g
                LEFT JOIN invoices i ON i.id = g.invoice_id
                WHERE g.invoice_item_id IS NULL
                  AND (g.invoice_id IS NULL OR i.status = 'paid')
                  AND COALESCE(i.auction_date, DATE(g.created_at)) BETWEEN ? AND ?";
        } else {
            $unpaidSql = "SELECT COUNT(*) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE i.status = 'unpaid' AND a.auction_no <> 0";
            $unpaidParams = [];
            $receiptsSql = "SELECT COALESCE(SUM(i.receipts_total), 0) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE i.status = 'paid' AND a.auction_no <> 0";
            $surchargeSql = 'SELECT COALESCE(SUM(i.surcharge_total), 0) FROM invoices i JOIN auctions a ON a.id = i.auction_id WHERE a.auction_no <> 0';
            $pendingSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'unpaid' AND i.status = 'paid'
                  AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')
                  AND {$notStock}";
            $paidSql = "SELECT COALESCE(SUM(ii.company_price), 0) FROM invoice_items ii
                WHERE ii.payment_status = 'paid' AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')
                  AND {$notStock}";
            $giftSql = "SELECT COALESCE(SUM(g.amount), 0)
                FROM gifts g
                LEFT JOIN invoices i ON i.id = g.invoice_id
                WHERE g.invoice_item_id IS NULL
                  AND (g.invoice_id IS NULL OR i.status = 'paid')";
        }

        $stmtU = $pdo->prepare($unpaidSql);
        $stmtU->execute($unpaidParams);
        $unpaidInvoices = (int) $stmtU->fetchColumn();

        $stmtR = $pdo->prepare($receiptsSql);
        $stmtR->execute($filtered ? $rangeParams : []);
        $receipts = $stmtR->fetchColumn();

        $stmtS = $pdo->prepare($surchargeSql);
        $stmtS->execute($filtered ? $rangeParams : []);
        $surcharge = $stmtS->fetchColumn();

        $stmtP = $pdo->prepare($pendingSql);
        $stmtP->execute($filtered ? $rangeParams : []);
        $pending = $stmtP->fetchColumn();

        $stmtPaid = $pdo->prepare($paidSql);
        $stmtPaid->execute($filtered ? $rangeParams : []);
        $paid = $stmtPaid->fetchColumn();

        $giftStmt = $pdo->prepare($giftSql);
        $giftStmt->execute($filtered ? $rangeParams : []);
        $giftPending = $giftStmt->fetchColumn();
        $pending = Money::add(Money::normalize((string) $pending), Money::normalize((string) $giftPending));

        if ($filtered) {
            $stockPendingSql = "SELECT COALESCE(SUM(s.amount), 0)
                FROM stocks s
                LEFT JOIN invoice_items ii ON ii.id = s.invoice_item_id
                WHERE (ii.id IS NULL OR ii.payment_status = 'unpaid')
                  AND DATE(s.created_at) BETWEEN ? AND ?";
            $stockPaidSql = "SELECT COALESCE(SUM(s.amount), 0)
                FROM stocks s
                JOIN invoice_items ii ON ii.id = s.invoice_item_id
                WHERE ii.payment_status = 'paid'
                  AND DATE(COALESCE(ii.paid_at, s.created_at)) BETWEEN ? AND ?";
            $stockParams = $rangeParams;
        } else {
            $stockPendingSql = "SELECT COALESCE(SUM(s.amount), 0)
                FROM stocks s
                LEFT JOIN invoice_items ii ON ii.id = s.invoice_item_id
                WHERE (ii.id IS NULL OR ii.payment_status = 'unpaid')";
            $stockPaidSql = "SELECT COALESCE(SUM(s.amount), 0)
                FROM stocks s
                JOIN invoice_items ii ON ii.id = s.invoice_item_id
                WHERE ii.payment_status = 'paid'";
            $stockParams = [];
        }
        $stockPendingStmt = $pdo->prepare($stockPendingSql);
        $stockPendingStmt->execute($stockParams);
        $pending = Money::add($pending, Money::normalize((string) $stockPendingStmt->fetchColumn()));
        $stockPaidStmt = $pdo->prepare($stockPaidSql);
        $stockPaidStmt->execute($stockParams);
        $paid = Money::add(Money::normalize((string) $paid), Money::normalize((string) $stockPaidStmt->fetchColumn()));

        $totalExpenses = null;
        try {
            $totalExpenses = (new ExpenseService())->amountTotal(0, 0, $from, $to)['total'];
        } catch (Throwable) {
            $totalExpenses = null;
        }

        return [
            'auctions' => $auctions,
            'companies' => $companies,
            'unpaid_invoices' => $unpaidInvoices,
            'total_receipts' => Money::normalize((string) $receipts),
            'total_surcharge' => Money::normalize((string) $surcharge),
            'pending_to_companies' => Money::normalize((string) $pending),
            'settlement_paid' => Money::normalize((string) $paid),
            'total_expenses' => $totalExpenses,
        ];
    }
}
