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

    /**
     * @return array<string, mixed>
     */
    private function computeStats(PDO $pdo, ?string $from, ?string $to): array
    {
        GiftService::ensureTable($pdo);

        $invWhere = '';
        $invParams = [];
        if ($from !== null && $to !== null) {
            $invWhere = ' WHERE DATE(created_at) BETWEEN ? AND ?';
            $invParams = [$from, $to];
        }

        $auctionsSql = 'SELECT COUNT(*) FROM auctions';
        $companiesSql = 'SELECT COUNT(*) FROM companies';
        $auctionParams = [];
        $companyParams = [];
        if ($from !== null && $to !== null) {
            $auctionsSql .= ' WHERE DATE(created_at) BETWEEN ? AND ?';
            $companiesSql .= ' WHERE DATE(created_at) BETWEEN ? AND ?';
            $auctionParams = [$from, $to];
            $companyParams = [$from, $to];
        }

        $stmtA = $pdo->prepare($auctionsSql);
        $stmtA->execute($auctionParams);
        $auctions = (int) $stmtA->fetchColumn();

        $stmtC = $pdo->prepare($companiesSql);
        $stmtC->execute($companyParams);
        $companies = (int) $stmtC->fetchColumn();

        $unpaidSql = "SELECT COUNT(*) FROM invoices{$invWhere}";
        if ($invWhere === '') {
            $unpaidSql = "SELECT COUNT(*) FROM invoices WHERE status = 'unpaid'";
            $unpaidParams = [];
        } else {
            $unpaidSql = "SELECT COUNT(*) FROM invoices WHERE status = 'unpaid' AND DATE(created_at) BETWEEN ? AND ?";
            $unpaidParams = $invParams;
        }
        $stmtU = $pdo->prepare($unpaidSql);
        $stmtU->execute($unpaidParams);
        $unpaidInvoices = (int) $stmtU->fetchColumn();

        // Total receipts = paid invoices only (manual paid copies settlement → receipts_total)
        if ($invWhere !== '') {
            $receiptsSql = "SELECT COALESCE(SUM(receipts_total), 0) FROM invoices WHERE status = 'paid' AND DATE(created_at) BETWEEN ? AND ?";
            $stmtR = $pdo->prepare($receiptsSql);
            $stmtR->execute($invParams);
        } else {
            $stmtR = $pdo->query("SELECT COALESCE(SUM(receipts_total), 0) FROM invoices WHERE status = 'paid'");
        }
        $receipts = $stmtR->fetchColumn();

        $surchargeSql = 'SELECT COALESCE(SUM(surcharge_total), 0) FROM invoices' . ($invWhere !== '' ? $invWhere : '');
        $stmtS = $pdo->prepare($surchargeSql);
        $stmtS->execute($invParams);
        $surcharge = $stmtS->fetchColumn();

        if ($from !== null && $to !== null) {
            $pendingSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'unpaid' AND DATE(i.created_at) BETWEEN ? AND ?";
            $paidSql = "SELECT COALESCE(SUM(ii.company_price), 0)
                FROM invoice_items ii
                JOIN invoices i ON i.id = ii.invoice_id
                WHERE ii.payment_status = 'paid' AND DATE(i.created_at) BETWEEN ? AND ?";
            $stmtP = $pdo->prepare($pendingSql);
            $stmtP->execute($invParams);
            $pending = $stmtP->fetchColumn();
            $stmtPaid = $pdo->prepare($paidSql);
            $stmtPaid->execute($invParams);
            $paid = $stmtPaid->fetchColumn();
        } else {
            $pending = $pdo->query("SELECT COALESCE(SUM(company_price), 0) FROM invoice_items WHERE payment_status = 'unpaid'")->fetchColumn();
            $paid = $pdo->query("SELECT COALESCE(SUM(company_price), 0) FROM invoice_items WHERE payment_status = 'paid'")->fetchColumn();
        }

        // Legacy gifts without invoice_item (new gifts land on invoice_items already)
        if ($from !== null && $to !== null) {
            $giftStmt = $pdo->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM gifts WHERE invoice_item_id IS NULL AND DATE(created_at) BETWEEN ? AND ?'
            );
            $giftStmt->execute($invParams);
            $giftPending = $giftStmt->fetchColumn();
        } else {
            $giftPending = $pdo->query(
                'SELECT COALESCE(SUM(amount), 0) FROM gifts WHERE invoice_item_id IS NULL'
            )->fetchColumn();
        }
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
