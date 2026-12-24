<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
$s = $stats ?? [];
?>
<div class="dashboard-greeting" data-page="dashboard">
    <div class="page-header__title-row">
        <h2>Dashboard</h2>
        <button type="button" class="btn btn-icon btn-outline" data-dash-filter aria-label="Date filter">
            <?php $name = 'filter'; require base_path('app/Views/partials/icon.php'); ?>
        </button>
    </div>
    <p class="page-header__meta"><span data-dash-range-label>All time</span></p>
</div>

<div class="stat-grid">
    <div class="card stat-card">
        <p class="stat-card__label">Auctions</p>
        <p class="stat-card__value" data-stat="auctions"><?= e((string) ($s['auctions'] ?? 0)) ?></p>
    </div>
    <div class="card stat-card">
        <p class="stat-card__label">Companies</p>
        <p class="stat-card__value" data-stat="companies"><?= e((string) ($s['companies'] ?? 0)) ?></p>
    </div>
    <div class="card stat-card">
        <p class="stat-card__label">Unpaid invoices</p>
        <p class="stat-card__value" data-stat="unpaid_invoices"><?= e((string) ($s['unpaid_invoices'] ?? 0)) ?></p>
    </div>
</div>

<div class="money-grid">
    <a class="card stat-card money-card stat-card--link" href="<?= e(url('/receipts')) ?>" data-receipts-link>
        <p class="stat-card__label">Total receipts</p>
        <p class="stat-card__value money" data-stat-money="total_receipts"><?= e(money_format_usd($s['total_receipts'] ?? null)) ?></p>
    </a>
    <div class="card stat-card money-card">
        <p class="stat-card__label">Total surcharge</p>
        <p class="stat-card__value money" data-stat-money="total_surcharge"><?= e(money_format_usd($s['total_surcharge'] ?? null)) ?></p>
    </div>
    <div class="card stat-card money-card money-card--pending">
        <p class="stat-card__label">Pending to companies</p>
        <p class="stat-card__value money" data-stat-money-inr="pending_to_companies"><?= e(money_format_inr($s['pending_to_companies'] ?? null)) ?></p>
    </div>
    <div class="card stat-card money-card">
        <p class="stat-card__label">Settlement paid</p>
        <p class="stat-card__value money text-success" data-stat-money-inr="settlement_paid"><?= e(money_format_inr($s['settlement_paid'] ?? null)) ?></p>
    </div>
    <a class="card stat-card money-card stat-card--link" href="<?= e(url('/expenses')) ?>">
        <p class="stat-card__label">Total expenses</p>
        <p class="stat-card__value money" data-stat-money-inr="total_expenses"><?= e(money_format_inr($s['total_expenses'] ?? null)) ?></p>
    </a>
</div>
<script type="module" src="<?= e(asset('js/pages/dashboard.js')) ?>"></script>
