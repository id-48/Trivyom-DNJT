<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Delivery</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
    </div>
</header>

<section data-page="delivery">
    <div class="filter-bar">
        <div class="chip-filter" role="group" aria-label="Delivery filter">
            <button type="button" class="chip-filter__btn is-active" data-tab="ready">Ready for ship</button>
            <button type="button" class="chip-filter__btn" data-tab="dispatched">Dispatched</button>
            <button type="button" class="chip-filter__btn" data-tab="all">All</button>
        </div>
        <label class="field field--inline">
            <span class="field__label">Date</span>
            <input class="input input--date" type="date" data-date />
        </label>
    </div>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="data-table data-table--responsive">
                <thead>
                    <tr>
                        <th>Lot</th>
                        <th>Auction</th>
                        <th>Client</th>
                        <th>Company</th>
                        <th>State</th>
                        <th>Tracking</th>
                        <th>Dispatched</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody data-table-body>
                    <tr><td colspan="8"><div class="skeleton skeleton-row"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/delivery.js')) ?>"></script>
