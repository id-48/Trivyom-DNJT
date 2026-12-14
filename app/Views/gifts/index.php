<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Gift</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
    </div>
    <div class="page-header__actions">
        <button type="button" class="btn btn-primary" data-add>
            <?php $name = 'plus'; require base_path('app/Views/partials/icon.php'); ?>
            Add Gift
        </button>
    </div>
</header>

<section data-page="gifts">
    <div class="filter-bar">
        <input class="input" type="search" data-search placeholder="Search client, company, auction…" autocomplete="off">
    </div>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="data-table data-table--responsive">
                <thead>
                    <tr>
                        <th>Auction</th>
                        <th>Client</th>
                        <th>Company</th>
                        <th>Amount</th>
                        <th>Notes</th>
                        <th>Date</th>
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
<script type="module" src="<?= e(asset('js/pages/gifts.js')) ?>"></script>
