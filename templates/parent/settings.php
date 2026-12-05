<?php

declare(strict_types=1);

use DropTime\Support\Lang;
use DropTime\Support\View;

/**
 * 「設定」。ログインの合言葉（他の家族に伝える用）。
 * コピーの動きは public/assets/app.js（JavaScript が無いとボタンは出ない）。
 *
 * @var string|null $sharePassphrase ハッシュと合うときだけ文字列。それ以外は null。
 */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));
?>
<h1 class="page-title"><?= $t('settings.title') ?></h1>

<section class="panel panel--highlight">
    <h2 class="panel__title"><?= $t('settings.pass_title') ?></h2>
    <?php if ($sharePassphrase !== null) : ?>
        <p class="panel__note"><?= $t('settings.pass_lead') ?></p>
        <p class="code-display" data-copy-source><?= $e($sharePassphrase) ?></p>
        <p class="settings__actions">
            <button type="button" class="button" data-copy-button
                data-text-done="<?= $t('settings.copied') ?>" hidden><?= $t('settings.copy') ?></button>
        </p>
        <p class="panel__note"><?= $t('settings.pass_note') ?></p>
    <?php else : ?>
        <p class="panel__note"><?= $t('settings.pass_unset') ?></p>
    <?php endif; ?>
</section>

<section class="panel">
    <h2 class="panel__title"><?= $t('settings.ios_title') ?></h2>
    <p class="panel__note"><?= $t('settings.ios_lead') ?></p>
    <ol class="howto">
        <?php foreach ([1 => [505, 95], 2 => [375, 225], 3 => [545, 385]] as $step => [$w, $h]) : ?>
            <li class="howto__step">
                <p class="howto__text"><?= $t('settings.ios_step' . $step) ?></p>
                <img class="howto__image" src="<?= $e($basePath) ?>/assets/howto/ios-step<?= $step ?>.png"
                    width="<?= $w ?>" height="<?= $h ?>" alt="<?= $t('settings.ios_alt' . $step) ?>" loading="lazy">
            </li>
        <?php endforeach; ?>
    </ol>
    <p class="panel__note"><?= $t('settings.ios_note') ?></p>
</section>
