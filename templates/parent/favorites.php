<?php

declare(strict_types=1);

use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var list<array<string, mixed>> $favoriteSwimmers */
/** @var string $query */
/** @var list<array<string, mixed>> $searchResults */
/** @var bool $searchExact */
/** @var int $maxFavorites */
/** @var string|null $issuedCode */
/** @var array{qrSvg: ?string, url: string, qrMinutes: int, urlHours: int}|null $issuedLink 作った直後の引き継ぎリンク */
/** @var array{type: string, message: string}|null $flash */
/** @var bool $firstAdded 1 人目を登録した直後か */
/** @var bool $hasMeets 大会データが 1 件でもあるか（無ければ検索できないことを伝える） */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

$isFull = count($favoriteSwimmers) >= $maxFavorites;
$favoriteIds = array_flip(array_map(static fn (array $s): int => (int) $s['id'], $favoriteSwimmers));
?>
<?php
/*
 * まだ 1 人も登録していない人（＝はじめて使う人）には、ページの頭に「まず選手を登録しよう」の案内と
 * 検索の欄をまとめて出す。登録済みの一覧（0 人）は出さない。ホームもここへ送ってくる（HomeController）。
 * 1 人目を登録した直後は、次に見るところ（次のレース・成績）への入口を出す。
 */
$isWelcome = $favoriteSwimmers === [];
?>
<?php if ($isWelcome) : ?>
    <section class="welcome" aria-labelledby="welcome-title">
        <p class="welcome__kicker"><?= $t('fav.welcome_kicker') ?></p>
        <h1 class="welcome__title" id="welcome-title"><?= $t('fav.welcome_title') ?></h1>
        <p class="welcome__lead"><?= $t('fav.welcome_lead') ?></p>
        <ol class="welcome__steps">
            <li><?= $t('fav.welcome_step1') ?></li>
            <li><?= $t('fav.welcome_step2') ?></li>
            <li><?= $t('fav.welcome_step3') ?></li>
        </ol>
        <?php if (!$hasMeets) : ?>
            <p class="welcome__note"><?= $t('fav.welcome_no_meets') ?></p>
        <?php endif; ?>
    </section>
<?php else : ?>
    <h1 class="page-title"><?= $t('fav.title') ?></h1>
<?php endif; ?>

<?php if ($flash !== null) : ?>
    <p class="alert alert--<?= $e($flash['type']) ?>" role="alert"><?= $e($flash['message']) ?></p>
<?php endif; ?>

<?php if ($firstAdded && !$isWelcome) : ?>
    <section class="panel panel--highlight first-added">
        <h2 class="panel__title"><?= $t('fav.first_title') ?></h2>
        <p class="panel__note"><?= $t('fav.first_note') ?></p>
        <div class="first-added__actions">
            <a class="button" href="<?= $view->url('home') ?>"><?= $t('fav.first_home') ?></a>
            <a class="button button--quiet" href="<?= $view->url('scores') ?>"><?= $t('fav.first_scores') ?></a>
        </div>
    </section>
<?php endif; ?>

<?php if ($issuedLink !== null) : ?>
    <?php // 作った直後の引き継ぎリンク。QR コードの SVG は QrCode::svg が作ったもので、利用者の入力を含まない。 ?>
    <section class="panel panel--highlight link-issued" id="issued-link">
        <h2 class="panel__title"><?= $t('fav.link_title') ?></h2>
        <?php if ($issuedLink['qrSvg'] !== null) : ?>
            <h3 class="link-issued__how"><?= $t('fav.link_qr_title') ?></h3>
            <p class="panel__note"><?= $t('fav.link_qr_note', $issuedLink['qrMinutes']) ?></p>
            <div class="link-issued__qr"><?= $issuedLink['qrSvg'] ?></div>
        <?php endif; ?>
        <h3 class="link-issued__how"><?= $t('fav.link_url_title') ?></h3>
        <p class="panel__note"><?= $t('fav.link_url_note', $issuedLink['urlHours']) ?></p>
        <div data-copy>
            <p class="link-issued__url" data-copy-source><?= $e($issuedLink['url']) ?></p>
            <p class="link-issued__actions">
                <button type="button" class="button" data-copy-button
                    data-text-done="<?= $t('fav.link_copied') ?>" hidden><?= $t('fav.link_copy') ?></button>
                <button type="button" class="button button--quiet" data-share-button
                    data-share-url="<?= $e($issuedLink['url']) ?>" hidden><?= $t('fav.link_share') ?></button>
            </p>
        </div>
        <p class="panel__note link-issued__caution"><?= $t('fav.link_caution') ?></p>
    </section>
<?php endif; ?>

<?php if ($issuedCode !== null) : ?>
    <section class="panel panel--highlight">
        <h2 class="panel__title"><?= $t('fav.issued_title') ?></h2>
        <p class="code-display time"><?= $e($issuedCode) ?></p>
        <p class="panel__note"><?= $t('fav.issued_note') ?></p>
    </section>
<?php endif; ?>

<?php if (!$isWelcome) : ?>
<section class="section">
    <h2 class="section__title"><?= $t('fav.registered') ?>
        <span class="section__count"><?= $t('fav.count', count($favoriteSwimmers), $maxFavorites) ?></span></h2>
    <?php if ($isFull) : ?>
        <p class="panel__note"><?= $t('fav.full_note', $maxFavorites) ?></p>
    <?php endif; ?>
    <ul class="swimmer-list">
        <?php foreach ($favoriteSwimmers as $swimmer) : ?>
            <li class="swimmer-row">
                <a class="swimmer-row__main" href="<?= $view->url('swimmers.show', ['swimmer' => (int) $swimmer['id']]) ?>">
                    <span class="swimmer-row__name"><?= $e($swimmer['full_name']) ?></span>
                    <span class="swimmer-row__meta">
                        <?php if ($swimmer['birth_year'] !== null) : ?><?= $t('common.born', (int) $swimmer['birth_year']) ?><?php endif; ?>
                        <?php if ($swimmer['team_name'] !== null) : ?> ・ <?= $e($swimmer['team_name']) ?><?php endif; ?>
                    </span>
                </a>
                <form method="post" action="<?= $view->url('favorites.remove') ?>">
                    <?= DropTime\Http\Csrf::field() ?>
                    <input type="hidden" name="swimmer_id" value="<?= $e($swimmer['id']) ?>">
                    <button type="submit" class="button button--quiet button--small"><?= $t('fav.remove') ?></button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="section<?= $isWelcome ? ' section--welcome-search' : '' ?>" id="search">
    <h2 class="section__title"><?= $t($isWelcome ? 'fav.welcome_search_title' : 'fav.search_title') ?></h2>
    <form method="get" action="<?= $view->url('favorites') ?>" class="search-form" role="search">
        <label class="field">
            <span class="field__label"><?= $t('fav.search_label') ?></span>
            <span class="suggest" data-suggest-url="<?= $view->url('favorites.suggest') ?>"
                  data-did-you-mean="<?= $t('fav.did_you_mean_short') ?>" data-registered="<?= $t('fav.registered') ?>">
                <input class="field__input" type="search" name="q" value="<?= $e($query) ?>" placeholder="<?= $t('fav.search_placeholder') ?>"
                       autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search"
                       role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="suggest-list">
                <ul class="suggest__list" id="suggest-list" role="listbox" hidden></ul>
            </span>
        </label>
        <button type="submit" class="button"><?= $t('fav.search_button') ?></button>
    </form>

    <?php if ($query !== '') : ?>
        <?php if ($searchResults === []) : ?>
            <p class="empty"><?= $t('fav.no_match', $query) ?></p>
        <?php else : ?>
            <?php if (!$searchExact) : ?>
                <p class="alert alert--info"><?= $t('fav.did_you_mean', $query) ?></p>
            <?php endif; ?>
            <ul class="swimmer-list">
                <?php foreach ($searchResults as $swimmer) : ?>
                    <li class="swimmer-row">
                        <a class="swimmer-row__main" href="<?= $view->url('swimmers.show', ['swimmer' => (int) $swimmer['id']]) ?>">
                            <span class="swimmer-row__name"><?= $e($swimmer['full_name']) ?></span>
                            <span class="swimmer-row__meta">
                                <?php if ($swimmer['birth_year'] !== null) : ?><?= $t('common.born', (int) $swimmer['birth_year']) ?><?php endif; ?>
                                <?php if ($swimmer['team_name'] !== null) : ?> ・ <?= $e($swimmer['team_name']) ?><?php endif; ?>
                            </span>
                        </a>
                        <?php if (isset($favoriteIds[(int) $swimmer['id']])) : ?>
                            <span class="badge badge--committed"><?= $t('fav.registered') ?></span>
                        <?php elseif ($isFull) : ?>
                            <span class="badge"><?= $t('fav.full_badge') ?></span>
                        <?php else : ?>
                            <form method="post" action="<?= $view->url('favorites.add') ?>">
                                <?= DropTime\Http\Csrf::field() ?>
                                <input type="hidden" name="swimmer_id" value="<?= $e($swimmer['id']) ?>">
                                <input type="hidden" name="back" value="/favorites?q=<?= $e(rawurlencode($query)) ?>">
                                <button type="submit" class="button button--small"><?= $t('fav.add') ?></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($isWelcome) : ?>
    <p class="panel__note"><?= $t('fav.welcome_transfer') ?> <a href="#transfer"><?= $t('fav.welcome_transfer_link') ?></a></p>
<?php endif; ?>

<section class="section" id="transfer">
    <h2 class="section__title"><?= $t('fav.transfer_title') ?></h2>
    <?php // まだ 1 人もいなければ、別の端末へ送るものが無いので、受け取る側だけを出す。 ?>
    <?php if (!$isWelcome) : ?>
    <div class="panel">
        <h3 class="panel__title"><?= $t('fav.export_title') ?></h3>
        <p class="panel__note"><?= $t('fav.export_note') ?></p>
        <form method="post" action="<?= $view->url('favorites.link') ?>">
            <?= DropTime\Http\Csrf::field() ?>
            <button type="submit" class="button"><?= $t('fav.link_button') ?></button>
        </form>
        <p class="panel__note"><?= $t('fav.code_alt_note') ?></p>
        <form method="post" action="<?= $view->url('favorites.code') ?>">
            <?= DropTime\Http\Csrf::field() ?>
            <button type="submit" class="button button--quiet"><?= $t('fav.issue_button') ?></button>
        </form>
    </div>
    <?php endif; ?>
    <div class="panel">
        <h3 class="panel__title"><?= $t('fav.import_title') ?></h3>
        <form method="post" action="<?= $view->url('favorites.claim') ?>">
            <?= DropTime\Http\Csrf::field() ?>
            <label class="field">
                <span class="field__label"><?= $t('fav.code_label') ?></span>
                <input class="field__input field__input--code" type="text" name="code" placeholder="XXXXX-XXXXX"
                       autocomplete="off" autocapitalize="characters" spellcheck="false">
            </label>
            <button type="submit" class="button"><?= $t('fav.claim_button') ?></button>
        </form>
        <p class="panel__note"><?= $t('fav.claim_note') ?></p>
    </div>
    <?php if ($favoriteSwimmers !== []) : ?>
        <div class="panel">
            <h3 class="panel__title"><?= $t('fav.forget_title') ?></h3>
            <p class="panel__note"><?= $t('fav.forget_note') ?></p>
            <form method="post" action="<?= $view->url('favorites.forget') ?>">
                <?= DropTime\Http\Csrf::field() ?>
                <button type="submit" class="button button--danger"><?= $t('fav.forget_button') ?></button>
            </form>
        </div>
    <?php endif; ?>
</section>
