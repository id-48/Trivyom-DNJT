<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Gift/Stock</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
    </div>
    <div class="page-header__actions">
        <button type="button" class="btn btn-primary" data-add>
            <?php $name = 'plus'; require base_path('app/Views/partials/icon.php'); ?>
            <span data-add-label>Add Gift</span>
        </button>
    </div>
</header>

<section data-page="gifts">
    <div class="filter-bar">
        <input class="input" type="search" data-search placeholder="Search client, company, auction…" autocomplete="off">
        <select class="select" data-shape-filter aria-label="Filter by shape" hidden>
            <option value="">All shapes</option>
        </select>
    </div>
    <div class="filter-bar filter-bar--chips">
        <div class="chip-filter" role="tablist" aria-label="Gift or Stock">
            <button type="button" class="chip-filter__btn is-active" role="tab" aria-selected="true" data-tab="gift">Gift</button>
            <button type="button" class="chip-filter__btn" role="tab" aria-selected="false" data-tab="stock">Stock</button>
        </div>
    </div>
    <div class="expense-summaries" data-stock-summaries hidden>
        <div class="card expense-balance" data-total-carat-card hidden>
            <p class="stat-card__label">Total Carat</p>
            <p class="stat-card__value" data-total-carat-value>—</p>
            <p class="page-header__meta">All stock</p>
        </div>
        <div class="card expense-balance" data-shape-carat-card hidden>
            <p class="stat-card__label">Shape Carat</p>
            <p class="stat-card__value" data-shape-carat-value>—</p>
            <p class="page-header__meta" data-shape-carat-name></p>
        </div>
    </div>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="data-table data-table--responsive">
                <thead data-table-head>
                    <tr>
                        <th>Auction</th>
                        <th>Client</th>
                        <th>Company</th>
                        <th>Amount</th>
                        <th>Notes</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody data-table-body>
                    <tr><td colspan="7"><div class="skeleton skeleton-row"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/gifts.js')) ?>"></script>
