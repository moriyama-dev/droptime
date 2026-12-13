<?php

declare(strict_types=1);

use DropTime\Http\Csrf;
use DropTime\Support\Lang;
use DropTime\Support\View;

/**
 * 「設定」の「端末の引き継ぎ」。お気に入りを別の端末で使う（送る・受け取る）と、この端末のお気に入りを消す。
 * 以前はお気に入りの画面のいちばん下にあった。操作は FavoritesController が受け、ここ（#transfer）へ戻してくる。
 *
 * 作った直後の QR コード・リンクと、コードは、それぞれ押したボタンのすぐ下に 1 回だけ出す（TransferIssued）。QR コードの SVG は
 * QrCode::svg が作ったもので、利用者の入力を含まない。コピーと共有のボタンは public/assets/app.js が動かす。
 *
 * @var bool $hasFavorites この端末にお気に入りが 1 人以上いるか（いなければ送る側と消す欄は出さない）
 * @var string|null $issuedCode
 * @var array{qrSvg: ?string, url: string, qrMinutes: int, urlHours: int}|null $issuedLink
 * @var array{type: string, message: string, where: string}|null $flash 引き継ぎの操作の結果（where が transfer・transfer-import のとき）
 *
 * 新しく出たもの（作った直後のコード・リンク、結果のお知らせ）には data-reveal を付ける。ボタンを押した位置のまま
 * 描いたあと、はみ出していれば app.js がその分だけずらして見せる。
 * @var DropTime\Support\View $view
 */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));
?>
<div id="transfer" class="transfer">
<?php // 引き継ぎの操作の結果。コード・リンクの入力の結果は、その欄の「引き継ぐ」のすぐ下に出す。 ?>
<?php if ($flash !== null && $flash['where'] !== 'transfer-import') : ?>
    <p class="alert alert--<?= $e($flash['type']) ?>" role="alert" data-reveal><?= $e($flash['message']) ?></p>
<?php endif; ?>

<?php // まだ 1 人もいなければ、別の端末へ送るものが無いので、受け取る側だけを出す。 ?>
<?php if ($hasFavorites) : ?>
    <section class="panel" aria-labelledby="export-title">
        <h2 class="panel__title" id="export-title"><?= $t('fav.export_title') ?></h2>
        <p class="panel__note"><?= $t('fav.export_note') ?></p>
        <form method="post" action="<?= $view->url('favorites.link') ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="button"><?= $t('fav.link_button') ?></button>
        </form>
        <?php // 作った直後の QR コードとリンクも、押したボタンのすぐ下に出す（画面もここへ合わせる・#issued-link）。 ?>
        <?php if ($issuedLink !== null) : ?>
            <div class="issued-code link-issued" id="issued-link" role="status" data-reveal>
                <p class="issued-code__label"><?= $t('fav.link_title') ?></p>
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
            </div>
        <?php endif; ?>
        <p class="panel__note transfer__alt"><?= $t('fav.code_alt_note') ?></p>
        <form method="post" action="<?= $view->url('favorites.code') ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="button button--quiet"><?= $t('fav.issue_button') ?></button>
        </form>
        <?php
        // 作った直後のコードは、押したボタンのすぐ下に出す（画面もここへ合わせる・#issued-code）。
        // 以前は欄のいちばん上に出していて、押しても何も起きないように見えた。
        ?>
        <?php if ($issuedCode !== null) : ?>
            <div class="issued-code" id="issued-code" role="status" data-reveal>
                <p class="issued-code__label"><?= $t('fav.issued_title') ?></p>
                <p class="code-display time"><?= $e($issuedCode) ?></p>
                <p class="panel__note"><?= $t('fav.issued_note') ?></p>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="panel" aria-labelledby="import-title">
    <h2 class="panel__title" id="import-title"><?= $t('fav.import_title') ?></h2>
    <form method="post" action="<?= $view->url('favorites.claim') ?>">
        <?= Csrf::field() ?>
        <label class="field">
            <span class="field__label"><?= $t('fav.code_label') ?></span>
            <input class="field__input field__input--code" type="text" name="code" placeholder="XXXXX-XXXXX"
                   autocomplete="off" autocapitalize="characters" spellcheck="false">
        </label>
        <button type="submit" class="button"><?= $t('fav.claim_button') ?></button>
    </form>
    <?php if ($flash !== null && $flash['where'] === 'transfer-import') : ?>
        <p class="alert alert--<?= $e($flash['type']) ?> transfer__result" role="alert" data-reveal><?= $e($flash['message']) ?></p>
    <?php endif; ?>
    <p class="panel__note"><?= $t('fav.claim_note') ?></p>
</section>

<?php if ($hasFavorites) : ?>
    <section class="panel" aria-labelledby="forget-title">
        <h2 class="panel__title" id="forget-title"><?= $t('fav.forget_title') ?></h2>
        <p class="panel__note"><?= $t('fav.forget_note') ?></p>
        <form method="post" action="<?= $view->url('favorites.forget') ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="button button--danger"><?= $t('fav.forget_button') ?></button>
        </form>
    </section>
<?php endif; ?>
</div>
