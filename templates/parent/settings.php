<?php

declare(strict_types=1);

use DropTime\Feedback\FeedbackForm;
use DropTime\Http\Csrf;
use DropTime\Support\Lang;
use DropTime\Support\View;

/**
 * 「設定」。ログインの合言葉（他の家族に伝える用）・端末の引き継ぎ・表示の言語・ホーム画面に追加する手順・ご意見を送る・
 * ログアウト・管理画面への入口。言語とログアウトは、上部バーを 1 段にするためにここへ移した。
 * コピーの動きは public/assets/app.js（JavaScript が無いとボタンは出ない）。
 * ご意見の欄は JavaScript なしで動く（気持ちの絵文字はラジオボタン）。
 *
 * @var string|null $sharePassphrase ハッシュと合うときだけ文字列。それ以外は null。
 * @var array{type: string, message: string, where: string}|null $flash
 * @var bool $hasFavorites この端末にお気に入りがいるか（端末の引き継ぎの送る側を出すか）
 * @var string|null $issuedCode 作った直後の引き継ぎコード（1 回だけ）
 * @var array{qrSvg: ?string, url: string, qrMinutes: int, urlHours: int}|null $issuedLink 作った直後の引き継ぎリンク（1 回だけ）
 * @var DropTime\Support\View $view
 */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));
?>
<?php
/*
 * ページを 5 つのジャンル（ログイン・端末の引き継ぎ・表示・使い方・ご意見）に分け、上に追従する目次を置く。
 * 目次は今どのジャンルを見ているかを光らせる（スクロールスパイ。public/assets/app.js の [data-spy]）。
 * JavaScript が無くても、目次はふつうのページ内リンクとして動く。
 * アイコンは 24×24 の SVG の path。
 */
$groups = [
    'account' => ['settings.group_account', 'M12 2a5 5 0 0 1 5 5v3h1a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h1V7a5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3v3h6V7a3 3 0 0 0-3-3zm0 9a2 2 0 0 0-1 3.7V19h2v-2.3A2 2 0 0 0 12 13z'],
    'device' => ['settings.group_device', 'M3 4h12a2 2 0 0 1 2 2v2h-2V6H3v10h8v2H3a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm12 6h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-6a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2zm0 2v8h6v-8h-6zm2 6h2v1h-2v-1z'],
    'display' => ['settings.group_display', 'M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm6.9 6a8 8 0 0 0-3.8-3.4c.6 1 1 2.2 1.3 3.4h2.5zM12 4.1c-.8 1.1-1.5 2.4-1.9 3.9h3.8c-.4-1.5-1.1-2.8-1.9-3.9zM4.3 14h3.1a16 16 0 0 1 0-4H4.3a8 8 0 0 0 0 4zm.8 2a8 8 0 0 0 3.8 3.4c-.6-1-1-2.2-1.3-3.4H5.1zm2.5-8c.3-1.2.7-2.4 1.3-3.4A8 8 0 0 0 5.1 8h2.5zM12 19.9c.8-1.1 1.5-2.4 1.9-3.9h-3.8c.4 1.5 1.1 2.8 1.9 3.9zM14.3 14a14 14 0 0 0 0-4H9.7a14 14 0 0 0 0 4h4.6zm.8 5.4a8 8 0 0 0 3.8-3.4h-2.5c-.3 1.2-.7 2.4-1.3 3.4zm1.5-5.4h3.1a8 8 0 0 0 0-4h-3.1a16 16 0 0 1 0 4z'],
    'howto' => ['settings.group_howto', 'M7 1h10a2 2 0 0 1 2 2v18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2zm0 4v14h10V5H7zm4 15v1h2v-1h-2zm0-11h2v2h2v2h-2v2h-2v-2H9v-2h2V9z'],
    'feedback' => ['settings.group_feedback', 'M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H8l-4 4V5a2 2 0 0 1 2-2zm3 5v2h10V8H7zm0 4v2h7v-2H7z'],
];
$groupHead = static function (string $id) use ($groups, $t): string {
    [$key, $icon] = $groups[$id];

    return '<header class="settings-group__head">'
        . '<span class="settings-icon settings-icon--' . $id . '" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="' . $icon . '"/></svg></span>'
        . '<span class="settings-group__text"><span class="settings-group__title" id="group-' . $id . '-title">' . $t($key) . '</span>'
        . '<span class="settings-group__desc">' . $t($key . '_desc') . '</span></span>'
        . '</header>';
};
?>
<h1 class="page-title"><?= $t('settings.title') ?></h1>

<div class="settings-layout">
<nav class="settings-nav" aria-label="<?= $t('settings.nav_label') ?>" data-spy-nav>
    <div class="settings-nav__track">
    <ul class="settings-nav__list">
        <?php foreach ($groups as $id => [$key, $icon]) : ?>
            <li>
                <a class="settings-nav__link" href="#group-<?= $id ?>" data-spy-link="group-<?= $id ?>">
                    <span class="settings-icon settings-icon--small settings-icon--<?= $id ?>" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="<?= $icon ?>"/></svg></span>
                    <span class="settings-nav__label"><?= $t($key) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <span class="settings-nav__indicator" aria-hidden="true" data-spy-indicator></span>
    </div>
</nav>

<div class="settings-body">
<section class="settings-group" id="group-account" aria-labelledby="group-account-title" data-spy>
<?= $groupHead('account') ?>

<section class="panel panel--highlight" id="passphrase">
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

<section class="panel" id="logout" aria-labelledby="logout-title">
    <h2 class="panel__title" id="logout-title"><?= $t('common.logout') ?></h2>
    <p class="panel__note"><?= $t('settings.logout_note') ?></p>
    <form method="post" action="<?= $view->url('logout') ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="button button--quiet"><?= $t('common.logout') ?></button>
    </form>
</section>
</section>

<?php
/*
 * 端末の引き継ぎ（お気に入りを別の端末で使う・この端末のお気に入りを消す）。以前はお気に入りの画面の下にあった。
 * 引き継ぎの操作の結果（$flash の where が transfer）は、ご意見の欄ではなくここに出す。
 */
$transferFlash = $flash !== null && str_starts_with($flash['where'], 'transfer') ? $flash : null;
$flash = $transferFlash === null ? $flash : null;
?>
<section class="settings-group" id="group-device" aria-labelledby="group-device-title" data-spy>
<?= $groupHead('device') ?>
<?= $view->partial('parent/_transfer', [
    'hasFavorites' => $hasFavorites,
    'issuedCode' => $issuedCode,
    'issuedLink' => $issuedLink,
    'flash' => $transferFlash,
]) ?>
</section>

<section class="settings-group" id="group-display" aria-labelledby="group-display-title" data-spy>
<?= $groupHead('display') ?>

<?php
/*
 * 表示の言語。最初は端末の言語の設定（Accept-Language）に合わせて出し、ここで選ぶとその端末では選んだ言語のままになる
 *（Kernel::resolveLanguage。?lang= を受けて Cookie に残し、このページへ戻す）。
 * 今の言語が読めない人でも選べるよう、選択肢はそれぞれの言語の名前で書く。
 */
$languages = ['en' => 'English', 'ja' => '日本語', 'yue' => '廣東話'];
?>
<section class="panel" id="language" aria-labelledby="language-title">
    <h2 class="panel__title" id="language-title"><?= $t('nav.language') ?> <span class="panel__title-sub" lang="en">Language</span></h2>
    <div class="lang-pick">
        <?php foreach ($languages as $code => $label) : ?>
            <?php if (Lang::current() === $code) : ?>
                <span class="lang-pick__item lang-pick__item--active" aria-current="true"><?= $e($label) ?></span>
            <?php else : ?>
                <a class="lang-pick__item" href="<?= $view->url('settings') ?>?lang=<?= $e($code) ?>" lang="<?= $code === 'yue' ? 'yue-Hant' : $e($code) ?>"><?= $e($label) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <p class="panel__note"><?= $t('settings.lang_note') ?></p>
</section>

</section>

<section class="settings-group" id="group-howto" aria-labelledby="group-howto-title" data-spy>
<?= $groupHead('howto') ?>

<?php
/*
 * 手順の画像。手順 1（アドレス欄）は文字が無いので全言語で共通。手順 2・3 は日本語の iPhone のスクリーンショットを、
 * bin/make-howto-images.php で英語・広東語の表示に作り替えたもの（ios-stepN-<言語>.png）。
 * 英語・広東語の手順 2 は「英語に翻訳」の行を切り落としてあるので背が低い。
 */
$howtoLang = Lang::current() === 'ja' ? '' : '-' . Lang::current();
$howtoImages = [
    1 => ['ios-step1.png', 505, 95],
    2 => $howtoLang === '' ? ['ios-step2.png', 375, 225] : ["ios-step2{$howtoLang}.png", 375, 145],
    3 => ["ios-step3{$howtoLang}.png", 545, 385],
];
?>
<section class="panel howto-panel" id="home-screen" aria-labelledby="howto-title">
    <div class="howto-hero">
        <div class="howto-hero__phone" aria-hidden="true">
            <span class="howto-hero__app">
                <img class="howto-hero__icon" src="<?= $e($basePath) ?>/assets/icons/icon-180.png" width="56" height="56" alt="">
                <span class="howto-hero__badge">＋</span>
            </span>
            <span class="howto-hero__name"><?= $e($appName) ?></span>
        </div>
        <div class="howto-hero__text">
            <p class="howto-hero__kicker"><?= $t('settings.ios_kicker') ?></p>
            <h2 class="panel__title howto-hero__title" id="howto-title"><?= $t('settings.ios_title') ?></h2>
        </div>
    </div>
    <p class="panel__note"><?= $t('settings.ios_lead') ?></p>
    <ol class="howto">
        <?php foreach ($howtoImages as $step => [$file, $w, $h]) : ?>
            <li class="howto__step">
                <p class="howto__text"><span class="howto__num" aria-hidden="true"><?= $step ?></span><?= $t('settings.ios_step' . $step) ?></p>
                <img class="howto__image" src="<?= $e($basePath) ?>/assets/howto/<?= $e($file) ?>"
                    width="<?= $w ?>" height="<?= $h ?>" alt="<?= $t('settings.ios_alt' . $step) ?>" loading="lazy">
            </li>
        <?php endforeach; ?>
        <li class="howto__step howto__step--done">
            <p class="howto__text"><span class="howto__num howto__num--done" aria-hidden="true">✓</span><?= $t('settings.ios_done') ?></p>
            <div class="howto-done" aria-hidden="true">
                <img class="howto-done__icon" src="<?= $e($basePath) ?>/assets/icons/icon-180.png" width="60" height="60" alt="">
                <span class="howto-done__name"><?= $e($appName) ?></span>
            </div>
        </li>
    </ol>
    <p class="panel__note"><?= $t('settings.ios_note') ?></p>
</section>

</section>

<section class="settings-group" id="group-feedback" aria-labelledby="group-feedback-title" data-spy>
<?= $groupHead('feedback') ?>

<section class="panel" id="feedback" aria-labelledby="feedback-title">
    <h2 class="panel__title" id="feedback-title"><?= $t('feedback.title') ?></h2>
    <?php if ($flash !== null) : ?>
        <p class="alert alert--<?= $e($flash['type']) ?>" role="alert" data-reveal><?= $e($flash['message']) ?></p>
    <?php endif; ?>
    <p class="panel__note"><?= $t('feedback.lead') ?></p>
    <form class="feedback" method="post" action="<?= $view->url('settings.feedback') ?>">
        <?= Csrf::field() ?>
        <fieldset class="feedback__group">
            <legend class="field__label"><?= $t('feedback.mood_label') ?></legend>
            <div class="mood">
                <?php foreach (FeedbackForm::MOODS as $value => $emoji) : ?>
                    <label class="mood__item">
                        <input class="mood__input" type="radio" name="mood" value="<?= $value ?>" required>
                        <span class="mood__face" aria-hidden="true"><?= $emoji ?></span>
                        <span class="mood__text"><?= $t('feedback.mood_' . $value) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <label class="field">
            <span class="field__label"><?= $t('feedback.category_label') ?></span>
            <select class="field__input" name="category">
                <option value=""><?= $t('feedback.choose') ?></option>
                <?php foreach (FeedbackForm::CATEGORIES as $category) : ?>
                    <option value="<?= $e($category) ?>"><?= $t('feedback.category_' . $category) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span class="field__label"><?= $t('feedback.screen_label') ?></span>
            <select class="field__input" name="screen">
                <option value=""><?= $t('feedback.choose') ?></option>
                <?php foreach (FeedbackForm::SCREENS as $screen) : ?>
                    <option value="<?= $e($screen) ?>"><?= $t('feedback.screen_' . $screen) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span class="field__label"><?= $t('feedback.message_label') ?></span>
            <textarea class="field__input feedback__message" name="message" rows="4"
                maxlength="<?= FeedbackForm::MAX_MESSAGE ?>" placeholder="<?= $t('feedback.message_placeholder') ?>"></textarea>
        </label>
        <p class="panel__note"><?= $t('feedback.privacy') ?></p>
        <button type="submit" class="button"><?= $t('feedback.send') ?></button>
    </form>
</section>
</section>
</div>
</div>

<?php // 管理画面への入口。子どもが迷い込まないよう、上部バーには置かず、いちばん下に控えめに置く（入るには管理者の合言葉が要る）。 ?>
<nav class="footer-nav">
    <a class="footer-nav__link" href="<?= $view->url('admin.home') ?>"><?= $t('common.admin_link') ?></a>
</nav>
