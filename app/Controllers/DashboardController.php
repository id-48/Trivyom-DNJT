<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\Money;

final class DashboardController
{
    public function index(Request $request): void
    {
        $pdo = Db::pdo();

        $auctions = (int) $pdo->query('SELECT COUNT(*) FROM auctions')->fetchColumn();
        $companies = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
        $invoices = (int) $pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn();
        $unpaidInvoices = (int) $pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'unpaid'")->fetchColumn();

        $receipts = $pdo->query('SELECT COALESCE(SUM(receipts_total), 0) FROM invoices')->fetchColumn();
        $pending = $pdo->query("SELECT COALESCE(SUM(company_price), 0) FROM invoice_items WHERE payment_status = 'unpaid'")->fetchColumn();

        $recent = $pdo->query(
            'SELECT i.id, i.bidcard_no, i.client_name, i.status, i.receipts_total, i.settlement_amount, a.auction_no
             FROM invoices i
             JOIN auctions a ON a.id = i.auction_id
             ORDER BY i.created_at DESC
             LIMIT 5'
        )->fetchAll();

        Response::html(View::render('dashboard', [
            'pageTitle' => 'Dashboard',
            'activeNav' => 'dashboard',
            'stats' => [
                'auctions' => $auctions,
                'companies' => $companies,
                'invoices' => $invoices,
                'unpaid_invoices' => $unpaidInvoices,
                'total_receipts' => Money::normalize((string) $receipts),
                'pending_to_companies' => Money::normalize((string) $pending),
            ],
            'recent' => $recent,
        ]));
    }
}
