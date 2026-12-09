<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>Auction</h1>
        <p class="page-header__meta"><span data-count>—</span></p>
    </div>
    <div class="page-header__actions">
        <button type="button" class="btn btn-primary" data-add>
            <?php $name = 'plus'; require base_path('app/Views/partials/icon.php'); ?>
            Add Auction
        </button>
    </div>
</header>

<section data-page="auctions">
    <div class="card card--flush">
        <div class="toolbar">
            <input class="input" type="search" data-search placeholder="Search auction no or file…" autocomplete="off">
        </div>
        <div class="table-wrap">
            <table class="data-table data-table--responsive">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Auction No</th>
                        <th>Total lots</th>
                        <th>File name</th>
                        <th>Uploaded</th>
                        <th></th>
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
<script type="module" src="<?= e(asset('js/pages/auctions.js')) ?>"></script>
