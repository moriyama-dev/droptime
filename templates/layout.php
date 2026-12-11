<?php

declare(strict_types=1);

use DropTime\Http\Auth;
use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var string $content */
/** @var string $appName */
/** @var array<string, string> $brand */
/** @var string $styleNonce */
/** @var string $basePath */
/** @var string $homeUrl */
/** @var string $currentPath */
/** @var array<string, string> $currentQuery */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

$isParent = Auth::isParent();

/*
 * 上部バーは 1 段。保護者・選手の画面ではアプリ名だけを出す（成績の見える量を増やすため）。
 * 言語の切り替えとログアウトは「設定」の中にあり、管理画面への入口は「設定」のいちばん下と
 * スケジュールの下にある。管理画面にいるときだけ、ユーザー画面へ戻るリンクを出す。
 * ログインの前は「設定」に入れないので、言語の切り替えをここに出す。
 */
$inAdmin = $currentPath === '/admin' || str_starts_with($currentPath, '/admin/');

/** タブの活性判定。トップは完全一致、それ以外は前方一致。 */
$active = static function (string $prefix) use ($currentPath): string {
    if ($prefix === '/') {
        return $currentPath === '/' ? ' tabbar__link--active' : '';
    }

    return str_starts_with($currentPath, $prefix) ? ' tabbar__link--active' : '';
};

/** 言語切り替えリンク。今いるページに ?lang= を付けて戻ってくる。 */
$langUrl = static function (string $code) use ($basePath, $currentPath, $currentQuery): string {
    $query = $currentQuery;
    $query['lang'] = $code;

    return $basePath . $currentPath . '?' . http_build_query($query);
};

$languages = ['en' => 'EN', 'ja' => '日本語', 'yue' => '廣東話'];

/** 管理用のタブの行き先（このレイアウトはルーターを持たないので、パスをここに書く。src/Http/routes.php と同じにする）。 */
$adminUrl = [
    'admin.home' => '/admin',
    'admin.fetch' => '/admin/fetch',
    'admin.feedback' => '/admin/feedback',
    'admin.tools' => '/admin/tools',
];
?>
<!doctype html>
<html lang="<?= $e(Lang::htmlLang()) ?>" data-base="<?= $e($basePath) ?>"<?= ($launchCacheClear ?? true) ? ' data-dt-cache="clear"' : '' ?>
    data-text-refreshing="<?= $t('app.refreshing') ?>" data-text-refresh-failed="<?= $t('app.refresh_failed') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow, noarchive, noimageindex">
<meta name="referrer" content="no-referrer">
<?php if (isset($refreshSeconds) && is_int($refreshSeconds) && $refreshSeconds > 0) : ?>
<meta http-equiv="refresh" content="<?= $refreshSeconds ?>">
<?php endif; ?>
<meta name="theme-color" content="<?= $e($brand['primary'] ?? '#0b4f6c') ?>">
<title><?= $e($appName) ?></title>
<link rel="stylesheet" href="<?= $e($basePath) ?>/assets/app.css?v=<?= $e((string) @filemtime(APP_ROOT . '/public/assets/app.css')) ?>">
<script src="<?= $e($basePath) ?>/assets/app.js?v=<?= $e((string) @filemtime(APP_ROOT . '/public/assets/app.js')) ?>"></script>
<link rel="manifest" href="<?= $e($basePath) ?>/manifest.json">
<link rel="apple-touch-icon" href="<?= $e($basePath) ?>/assets/icons/icon-180.png">
<link rel="icon" href="<?= $e($basePath) ?>/assets/icons/icon-192.png" type="image/png">
<style nonce="<?= $e($styleNonce) ?>">
:root {
    --dt-primary: <?= $e($brand['primary'] ?? '#0b4f6c') ?>;
    --dt-accent: <?= $e($brand['accent'] ?? '#00c2a8') ?>;
}
</style>
</head>
<body<?= $isParent ? ' class="has-tabbar"' : '' ?>>
<a class="skip" href="#main"><?= $t('nav.skip') ?></a>
<?php $previewMode = DropTime\Http\Preview::mode(); ?>
<?php if ($previewMode !== null) : ?>
    <?php // 管理者が利用者の画面を試している印と、ふだんの画面（管理画面）へ戻るボタン。src/Http/Preview.php ?>
    <form class="preview-bar" method="post" action="<?= $e($basePath) ?>/preview/end">
        <?= DropTime\Http\Csrf::field() ?>
        <span class="preview-bar__label"><?= $t($previewMode === DropTime\Http\Preview::MODE_NEW ? 'preview.bar_new' : 'preview.bar_member') ?></span>
        <button type="submit" class="preview-bar__end"><?= $t('preview.end') ?></button>
    </form>
<?php endif; ?>
<header class="topbar">
    <a class="topbar__name" href="<?= $e($homeUrl) ?>"><?= $e($appName) ?></a>
    <?php if ($isParent && $inAdmin) : ?>
        <a class="topbar__switch" href="<?= $e($basePath) ?>/"><?= $t('nav.to_parent') ?></a>
    <?php elseif (!$isParent) : ?>
        <?php // ログインの前は「設定」に入れないので、言語の切り替えをここに出す。 ?>
        <nav class="langswitch" aria-label="<?= $t('nav.language') ?>">
            <?php foreach ($languages as $code => $label) : ?>
                <?php if (Lang::current() === $code) : ?>
                    <span class="langswitch__item langswitch__item--active" aria-current="true"><?= $e($label) ?></span>
                <?php else : ?>
                    <a class="langswitch__item" href="<?= $e($langUrl($code)) ?>" lang="<?= $code === 'yue' ? 'yue-Hant' : $e($code) ?>"><?= $e($label) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</header>
<main id="main" class="main">
<?= $content ?>
</main>
<?php
/*
 * 管理画面にいるとき（管理の合言葉を通ったあと）は、下部のタブを管理用に替える。
 * 保護者用のタブのままだと、ご意見・テストへの入口が長いページのいちばん下にしか無く、携帯で遠い。
 * 保護者の画面へは、上部バーの「ユーザー画面」で戻る。
 */
$adminTabs = [
    ['admin.home', 'admin.nav_home', 'M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z',
        $currentPath === '/admin'],
    ['admin.fetch', 'admin.nav_fetch', 'M11 4h2v9.2l3.3-3.3 1.4 1.4L12 17l-5.7-5.7 1.4-1.4L11 13.2V4zM5 18h14v2H5v-2z',
        str_starts_with($currentPath, '/admin/fetch')],
    ['admin.feedback', 'admin.nav_feedback', 'M4 4h16a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H10l-5 4v-4H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z',
        str_starts_with($currentPath, '/admin/feedback')],
    ['admin.tools', 'admin.nav_tools', 'M9 3h6v2h-1v4.6l4.6 8A1.6 1.6 0 0 1 17.2 20H6.8a1.6 1.6 0 0 1-1.4-2.4L10 9.6V5H9V3z',
        str_starts_with($currentPath, '/admin/tools')],
];
?>
<?php if ($isParent && $inAdmin && Auth::isAdmin()) : ?>
    <nav class="tabbar" aria-label="<?= $t('admin.nav_label') ?>">
        <?php foreach ($adminTabs as [$route, $label, $icon, $isActive]) : ?>
            <a class="tabbar__link<?= $isActive ? ' tabbar__link--active' : '' ?>" href="<?= $e($basePath . $adminUrl[$route]) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $icon ?>"/></svg>
                <span><?= $t($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
<?php elseif ($isParent) : ?>
    <nav class="tabbar" aria-label="<?= $e($appName) ?>">
        <a class="tabbar__link<?= $active('/') ?>" href="<?= $e($basePath) ?>/">
            <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 17c1.5 0 1.5-1.2 3.3-1.2S9.2 17 11 17s1.9-1.2 3.7-1.2S16.5 17 18.3 17 20 15.8 20 15.8V18c-1.5 0-1.7 1-3.4 1-1.8 0-1.9-1-3.7-1s-1.8 1-3.6 1c-1.7 0-1.9-1-3.3-1zm9.5-11.5a2 2 0 1 1 4 0 2 2 0 0 1-4 0zM4 13.5s2.8-4.7 5.2-6.4c1.5-1 3 .7 2 2-1 1.4-3.1 3-3.1 3s1.4.8 2.9.8c2 0 2.6-1.4 4.5-1.4v2.3c-1.7 0-1.9 1.1-3.7 1.1s-1.9-1.1-3.7-1.1S6 15 4 13.5z"/></svg>
            <span><?= $t('nav.next') ?></span>
        </a>
        <a class="tabbar__link<?= $active('/scores') ?>" href="<?= $e($basePath) ?>/scores">
            <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6h6v14H9V6zM3 11h6v9H3v-9zm12 3h6v6h-6v-6z"/></svg>
            <span><?= $t('nav.scores') ?></span>
        </a>
        <a class="tabbar__link<?= $active('/meets') ?>" href="<?= $e($basePath) ?>/meets">
            <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zm1 2v12h12V6H6zm2 3h8v2H8V9zm0 4h5v2H8v-2z"/></svg>
            <span><?= $t('nav.meets') ?></span>
        </a>
        <a class="tabbar__link<?= $active('/favorites') ?><?= $active('/swimmers') ?>" href="<?= $e($basePath) ?>/favorites">
            <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.3 4.8 13a4.7 4.7 0 0 1 0-6.6 4.6 4.6 0 0 1 6.5 0l.7.7.7-.7a4.6 4.6 0 0 1 6.5 0 4.7 4.7 0 0 1 0 6.6L12 20.3z"/></svg>
            <span><?= $t('nav.favorites') ?></span>
        </a>
        <a class="tabbar__link<?= $active('/settings') ?>" href="<?= $e($basePath) ?>/settings">
            <svg class="tabbar__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.49.49 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.48.48 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96a.49.49 0 0 0-.59.22L2.74 8.87a.47.47 0 0 0 .12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32a.48.48 0 0 0-.12-.61l-2.01-1.58zM12 15.6a3.6 3.6 0 1 1 0-7.2 3.6 3.6 0 0 1 0 7.2z"/></svg>
            <span><?= $t('nav.settings') ?></span>
        </a>
    </nav>
<?php endif; ?>
</body>
</html>
