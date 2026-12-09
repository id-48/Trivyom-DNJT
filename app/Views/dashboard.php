<?php
declare(strict_types=1);
/** @var array<string, mixed> $stats */
/** @var array<int, array<string, mixed>> $recent */
$s = $stats ?? [];
?>
<div class="dashboard-greeting">
    <h2>Dashboard</h2>
    <p class="text-muted">Overview of auctions, invoices, and settlements.</p>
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
        <p class="stat-card__label">Invoices</p>
        <p class="stat-card__value"><?= e((string) ($s['invoices'] ?? 0)) ?></p>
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
        <p class="stat-card__value money"><?= e(money_format_usd($s['pending_to_companies'] ?? null)) ?></p>
    </div>
</div>

<section class="card">
    <header class="page-header" style="margin-bottom:0">
        <h1>Recent invoices</h1>
    </header>
    <?php if (empty($recent)): ?>
        <div class="empty-state">
            <svg class="icon" aria-hidden="true"><use href="#icon-file-text"></use></svg>
            <p class="empty-state__title">No invoices</p>
            <p>Upload a PDF to create one.</p>
        </div>
    <?php else: ?>
        <ul class="recent-list">
            <?php foreach ($recent as $row): ?>
                <li class="recent-list__item">
                    <div>
                        <strong><?= e($row['client_name']) ?></strong>
                        <p class="recent-list__meta">
                            Auction #<?= e((string) $row['auction_no']) ?> · Bidcard <?= e($row['bidcard_no']) ?>
                        </p>
                    </div>
                    <div style="text-align:right">
                        <span class="badge badge--<?= $row['status'] === 'paid' ? 'paid' : 'unpaid' ?>"><?= e(ucfirst($row['status'])) ?></span>
                        <p class="money" style="margin-top:6px"><?= e(money_format_usd($row['receipts_total'] ?? null)) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>