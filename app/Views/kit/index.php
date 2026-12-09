<?php
declare(strict_types=1);
?>
<header class="page-header">
    <div>
        <h1>UI Kit</h1>
        <p class="page-header__meta">Ivory Luxe components (debug only)</p>
    </div>
</header>

<section data-page="kit">
    <section class="kit-section">
        <h3>Buttons</h3>
        <div class="kit-row">
            <button type="button" class="btn btn-primary">Primary</button>
            <button type="button" class="btn btn-outline">Outline</button>
            <button type="button" class="btn btn-danger">Danger</button>
            <button type="button" class="btn btn-ghost">Ghost</button>
        </div>
    </section>

    <section class="kit-section">
        <h3>Chips &amp; badges</h3>
        <div class="kit-row">
            <span class="chip">Supplier Co.</span>
            <span class="badge badge--paid">Paid</span>
            <span class="badge badge--unpaid">Unpaid</span>
            <span class="badge badge--pending">Pending</span>
        </div>
    </section>

    <section class="kit-section">
        <h3>Inputs</h3>
        <div class="field" style="max-width:320px">
            <label class="field__label">Text field</label>
            <input class="input" placeholder="Type here">
        </div>
    </section>

    <section class="kit-section">
        <h3>Feedback</h3>
        <div class="kit-row">
            <button type="button" class="btn btn-outline" data-toast-success>Toast success</button>
            <button type="button" class="btn btn-outline" data-toast-error>Toast error</button>
            <button type="button" class="btn btn-outline" data-open-dialog>Open dialog</button>
        </div>
    </section>

    <section class="kit-section">
        <h3>Search select</h3>
        <div style="max-width:320px" data-search-select-demo></div>
    </section>

    <section class="kit-section" data-expand-demo>
        <h3>Expandable row</h3>
        <article class="expand-card">
            <div class="expand-card__summary">
                <div class="expand-card__main"><strong>Sample invoice row</strong></div>
            </div>
            <button type="button" class="btn btn-icon btn-outline expand-card__toggle expand-card__chevron" aria-label="Toggle">
                <svg class="icon expand-card__chevron"><use href="<?= e(asset('icons/sprite.svg')) ?>#icon-chevron-down"></use></svg>
            </button>
            <div class="expand-card__body">
                <div class="expand-card__inner">
                    <div class="expand-card__content"><p class="text-muted">Expanded content</p></div>
                </div>
            </div>
        </article>
    </section>
</section>
<script type="module" src="<?= e(asset('js/pages/kit.js')) ?>"></script>