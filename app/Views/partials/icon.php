<?php
declare(strict_types=1);
/**
 * @var string $name  Icon id without icon- prefix (e.g. home)
 * @var string|null $class
 */
$iconClass = $class ?? 'icon';
?>
<svg class="<?= e($iconClass) ?>" aria-hidden="true"><use href="#icon-<?= e($name) ?>"></use></svg>