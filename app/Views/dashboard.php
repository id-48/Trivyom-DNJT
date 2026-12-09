<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
$s = $stats ?? [];
?>
<div class="dashboard-greeting">
    <h2>Dashboard</h2>
    <p class="text-muted">Overview of auctions, companies, and settlements.</p>
</div>

<div class="stat-grid">
    <div class="card stat-card">
        <p class="stat-card__label">Auctions</p>
        <p class="stat-card__value"><?= e((string) ($s['auctions'] ?? 0)) ?></p>
    </div>
    <div class="card stat-card">
        <p class="stat-card__label">Companies</p>
        <p class="stat-card__value"><?= e((string) ($s['companies'] ?? 0)) ?></p>
    </div>
    <div class="card stat-card">
        <p class="stat-card__label">Unpaid invoices</p>
        <p class="stat-card__value"><?= e((string) ($s['unpaid_invoices'] ?? 0)) ?></p>
    </div>
</div>

<div class="money-grid">
    <div class="card stat-card money-card">
        <p class="stat-card__label">Total receipts</p>
        <p class="stat-card__value money"><?= e(money_format_usd($s['total_receipts'] ?? null)) ?></p>
    </div>
    <div class="card stat-card money-card money-card--pending">
        <p class="stat-card__label">Pending to companies</p>
        <p class="stat-card__value money"><?= e(money_format_inr($s['pending_to_companies'] ?? null)) ?></p>
    </div>
    <div class="card stat-card money-card">
        <p class="stat-card__label">Settlement paid</p>
        <p class="stat-card__value money text-success"><?= e(money_format_inr($s['settlement_paid'] ?? null)) ?></p>
    </div>
</div>
