<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Settlement</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
        <p class="text-sm text-muted" style="margin-top:4px">Totals from invoice lot amounts (INR). Settle → bill no + select lots → mark paid.</p>
    </div>
</header>

<section data-page="settlements">
    <div class="card card--flush">
        <div class="toolbar">
            <input class="input" type="search" data-search placeholder="Search company…" autocomplete="off">
        </div>
        <div class="table-wrap">
            <table class="data-table data-table--responsive">
                <thead>
                    <tr>
                        <th>Company</th>
                        <th>Total</th>
                        <th>Paid</th>
                        <th>Pending</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody data-table-body>
                    <tr><td colspan="5"><div class="skeleton skeleton-row"></div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/settlements.js')) ?>"></script>
