<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Settlement</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
        <p class="text-sm text-muted" style="margin-top:4px">Amounts in INR. Tap a row or Settle to record company payments.</p>
    </div>
</header>

<section class="card card--flush" data-page="settlements">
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
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/settlements.js')) ?>"></script>