<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Invoice</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
    </div>
    <div class="page-header__actions">
        <button type="button" class="btn btn-outline" data-barcode aria-label="Scan barcode">
            <?php $name = 'scan'; require base_path('app/Views/partials/icon.php'); ?>
            Scan
        </button>
        <button type="button" class="btn btn-primary" data-add>
            <?php $name = 'plus'; require base_path('app/Views/partials/icon.php'); ?>
            Add Invoice
        </button>
    </div>
</header>

<section data-page="invoices">
    <div class="filter-bar">
        <input class="input" type="search" data-search placeholder="Search client, bidcard, auction…" autocomplete="off">
    </div>
    <div class="filter-bar filter-bar--chips">
        <div class="chip-filter" role="group" aria-label="Status filter">
            <button type="button" class="chip-filter__btn is-active" data-status-filter="">All</button>
            <button type="button" class="chip-filter__btn" data-status-filter="paid">Paid</button>
            <button type="button" class="chip-filter__btn" data-status-filter="unpaid">Unpaid</button>
        </div>
    </div>
    <div data-invoice-list></div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/invoices.js')) ?>"></script>
