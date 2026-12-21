<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\GiftService;
use App\Services\Money;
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
        $invDate = $this->invoiceDateSql('i');
        $filtered = $from !== null && $to !== null;

        if ($filtered) {
            $auctionsSql = "SELECT COUNT(DISTINCT a.id)
                FROM auctions a
                JOIN invoices i ON i.auction_id = a.id
                WHERE {$invDate} BETWEEN ? AND ?";
            $companiesSql = "SELECT COUNT(DISTINCT c.id)
                FROM companies c
                JOIN invoice_items ii ON ii.company_id = c.id
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE {$invDate} BETWEEN ? AND ?";
            $rangeParams = [$from, $to];
        } else {
            $auctionsSql = 'SELECT COUNT(*) FROM auctions';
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
            $unpaidSql = "SELECT COUNT(*) FROM invoices i WHERE i.status = 'unpaid' AND {$invDate} BETWEEN ? AND ?";
            $unpaidParams = $rangeParams;
            $receiptsSql = "SELECT COALESCE(SUM(i.receipts_total), 0) FROM invoices i WHERE i.status = 'paid' AND {$invDate} BETWEEN ? AND ?";
            $surchargeSql = "SELECT COALESCE(SUM(i.surcharge_total), 0) FROM invoices i WHERE {$invDate} BETWEEN ? AND ?";
            $pendingSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'unpaid' AND i.status = 'paid'
                  AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched') AND {$invDate} BETWEEN ? AND ?";
            $paidSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'paid' AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')
                  AND {$invDate} BETWEEN ? AND ?";
            $giftSql = "SELECT COALESCE(SUM(g.amount), 0)
                FROM gifts g
                LEFT JOIN invoices i ON i.id = g.invoice_id
                WHERE g.invoice_item_id IS NULL
                  AND (g.invoice_id IS NULL OR i.status = 'paid')
                  AND COALESCE(i.auction_date, DATE(g.created_at)) BETWEEN ? AND ?";
        } else {
            $unpaidSql = "SELECT COUNT(*) FROM invoices WHERE status = 'unpaid'";
            $unpaidParams = [];
            $receiptsSql = "SELECT COALESCE(SUM(receipts_total), 0) FROM invoices WHERE status = 'paid'";
            $surchargeSql = 'SELECT COALESCE(SUM(surcharge_total), 0) FROM invoices';
            $pendingSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'unpaid' AND i.status = 'paid'
                  AND ii.fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')";
            $paidSql = "SELECT COALESCE(SUM(company_price), 0) FROM invoice_items
                WHERE payment_status = 'paid' AND fulfillment_state IN ('buy', 'ready_for_ship', 'dispatched')";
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

        return [
            'auctions' => $auctions,
            'companies' => $companies,
            'unpaid_invoices' => $unpaidInvoices,
            'total_receipts' => Money::normalize((string) $receipts),
            'total_surcharge' => Money::normalize((string) $surcharge),
            'pending_to_companies' => Money::normalize((string) $pending),
            'settlement_paid' => Money::normalize((string) $paid),
        ];
    }
}
