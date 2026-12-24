<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Total receipts</h1>
        <p class="page-header__meta"><span data-count>—</span> · <span data-dash-range-label>All time</span></p>
    </div>
    <div class="page-header__actions">
        <button type="button" class="btn btn-icon btn-outline" data-dash-filter aria-label="Date filter">
            <?php $name = 'filter'; require base_path('app/Views/partials/icon.php'); ?>
        </button>
    </div>
</header>

<section data-page="receipts">
    <div class="receipts-summary card">
        <p class="stat-card__label">Total receipts</p>
        <p class="stat-card__value money" data-receipts-total>—</p>
    </div>
    <div class="filter-bar">
        <input class="input" type="search" data-search placeholder="Search client, auction, bidcard…" autocomplete="off">
    </div>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="data-table data-table--responsive">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Auction no</th>
                        <th>Client name</th>
                        <th>Invoice date</th>
                        <th>Invoice no</th>
                        <th>Lot total</th>
                        <th>Buyers premium</th>
                        <th>Charges</th>
                        <th>Surcharge</th>
                        <th>Customer balance</th>
                        <th>Receipts</th>
                    </tr>
                </thead>
                <tbody data-table-body>
                    <tr><td colspan="11"><div class="skeleton skeleton-row"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/receipts.js')) ?>"></script>
