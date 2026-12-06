<?php

declare(strict_types=1);

use DropTime\Feedback\FeedbackForm;
use DropTime\Http\Csrf;
use DropTime\Support\Lang;
use DropTime\Support\View;

/**
 * 「設定」。ログインの合言葉（他の家族に伝える用）・表示の言語・ホーム画面に追加する手順・ご意見を送る・
 * ログアウト・管理画面への入口。言語とログアウトは、上部バーを 1 段にするためにここへ移した。
 * コピーの動きは public/assets/app.js（JavaScript が無いとボタンは出ない）。
 * ご意見の欄は JavaScript なしで動く（気持ちの絵文字はラジオボタン）。
 *
 * @var string|null $sharePassphrase ハッシュと合うときだけ文字列。それ以外は null。
 * @var array{type: string, message: string}|null $flash
 * @var DropTime\Support\View $view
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

<section class="panel" id="feedback" aria-labelledby="feedback-title">
    <h2 class="panel__title" id="feedback-title"><?= $t('feedback.title') ?></h2>
    <?php if ($flash !== null) : ?>
        <p class="alert alert--<?= $e($flash['type']) ?>" role="alert"><?= $e($flash['message']) ?></p>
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

<section class="panel" id="logout" aria-labelledby="logout-title">
    <h2 class="panel__title" id="logout-title"><?= $t('common.logout') ?></h2>
    <p class="panel__note"><?= $t('settings.logout_note') ?></p>
    <form method="post" action="<?= $view->url('logout') ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="button button--quiet"><?= $t('common.logout') ?></button>
    </form>
</section>

<?php // 管理画面への入口。子どもが迷い込まないよう、上部バーには置かず、いちばん下に控えめに置く（入るには管理者の合言葉が要る）。 ?>
<nav class="footer-nav">
    <a class="footer-nav__link" href="<?= $view->url('admin.home') ?>"><?= $t('common.admin_link') ?></a>
</nav>
