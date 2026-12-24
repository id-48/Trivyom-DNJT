<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Expense</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
    </div>
</header>

<section data-page="expenses">
    <div class="filter-bar">
        <input class="input" type="search" data-search placeholder="Search title, name…" autocomplete="off">
        <select class="select" data-person-filter aria-label="Filter by name">
            <option value="">All names</option>
        </select>
        <select class="select" data-category-filter aria-label="Filter by category">
            <option value="">All categories</option>
        </select>
    </div>
    <div class="card expense-balance" data-balance-card hidden>
        <p class="stat-card__label">Available Balance</p>
        <p class="stat-card__value money" data-balance-value>—</p>
        <p class="page-header__meta" data-balance-name></p>
    </div>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="data-table data-table--responsive expense-table">
                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Amount</th>
                        <th>Time</th>
                    </tr>
                </thead>
                <tbody data-table-body>
                    <tr><td colspan="6"><div class="skeleton skeleton-row"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/expenses.js')) ?>"></script>
