<?php

declare(strict_types=1);

use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var string $state 'ready'（使える）・'invalid'（期限切れ・使用済み・間違い）・'locked'（間違いが続いた） */
/** @var string $token */
/** @var int $replaces この端末にすでにある、別のお気に入りの人数 */
/** @var int $lockedMinutes */
/** @var bool $isParent */
/** @var string $appName */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));
?>
<h1 class="page-title"><?= $e($appName) ?></h1>

<?php if ($state === 'ready') : ?>
    <section class="panel panel--highlight link-open">
        <h2 class="panel__title"><?= $t('link.title') ?></h2>
        <p class="panel__note"><?= $t('link.lead') ?></p>
        <?php if ($replaces > 0) : ?>
            <p class="alert alert--info"><?= $t('link.replaces', $replaces) ?></p>
        <?php endif; ?>
        <?php // 開いただけでは使わない（先読みで無効にならないように）。このボタンで使う。 ?>
        <form method="post" action="<?= $view->url('link.claim') ?>">
            <?= DropTime\Http\Csrf::field() ?>
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <button type="submit" class="button"><?= $t('link.button') ?></button>
        </form>
    </section>
<?php else : ?>
    <p class="alert" role="alert"><?= $state === 'locked' ? $t('auth.locked', $lockedMinutes) : $t('link.invalid') ?></p>
    <p>
        <?php if ($isParent) : ?>
            <a class="button button--quiet" href="<?= $view->url('favorites') ?>"><?= $t('link.to_favorites') ?></a>
        <?php else : ?>
            <a class="button button--quiet" href="<?= $view->url('login') ?>"><?= $t('link.to_login') ?></a>
        <?php endif; ?>
    </p>
<?php endif; ?>
