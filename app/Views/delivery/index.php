<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div class="page-header__lead">
        <div class="page-header__title-row">
            <h1>Delivery</h1>
            <button type="button" class="btn btn-icon btn-outline" data-date-filter aria-label="Date filter">
                <?php $name = 'filter'; require base_path('app/Views/partials/icon.php'); ?>
            </button>
        </div>
        <p class="page-header__meta"><span data-count>—</span> <span data-filter-label class="text-muted"></span></p>
    </div>
</header>

<section data-page="delivery">
    <div class="filter-bar filter-bar--chips">
        <div class="chip-filter" role="group" aria-label="Delivery filter">
            <button type="button" class="chip-filter__btn is-active" data-tab="ready">Ready for ship</button>
            <button type="button" class="chip-filter__btn" data-tab="dispatched">Dispatched</button>
            <button type="button" class="chip-filter__btn" data-tab="all">All</button>
        </div>
    </div>
    <div class="delivery-list" data-delivery-list>
        <div class="skeleton skeleton-row"></div>
    </div>
    <div data-pagination></div>
</section>
<script type="module" src="<?= e(asset('js/pages/delivery.js')) ?>"></script>
