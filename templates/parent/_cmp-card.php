<?php

declare(strict_types=1);

use DropTime\Domain\SwimTime;
use DropTime\Support\Lang;
use DropTime\Support\View;

/**
 * 1 つの泳ぎと、その 1 つ前の比較のカード（LatestComparison の races の 1 件）。成績タブの ① で使う。
 *
 * 主役は「前回から縮めた秒数」。大きな数字で出し、画面に入ると 0 から数え上がる
 *（public/assets/app.js の data-countup。JavaScript が無ければ最初から結果の数字が出る）。
 * 以前は 2 本の棒の長さで比べていたが、タイムに比例した棒では 1〜2 秒の差が数 px にしかならず、
 * 伸びが絵として伝わらなかった。
 *
 * 遅くなった回・同じタイム・プールの長さが違う回は、小さな灰色の文字で淡々と出す。
 * 「前回と比べる」を切ると .is-prev が隠れ、今回のタイムだけが残る。
 */
/** @var array<string, mixed> $race */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

/**
 * 訳文の中の秒数だけを大きな数字にする。言語によって数字の位置が違う
 *（「1.50 秒 速くなった！」「快咗 1.50 秒！」）ので、訳文に目印を入れてから差し替える。
 */
$withBigNumber = static function (string $key, int $centiseconds) use ($e): string {
    $number = '<span class="cmp-delta__num time" data-countup="' . $centiseconds . '">'
        . $e(SwimTime::formatGap($centiseconds)) . '</span>';

    return str_replace('{n}', $number, $e(Lang::t($key, '{n}')));
};
?>
<?php $swim = $race['swim']; $previous = $race['previous']; ?>
<article class="cmp-card rise<?= $race['highlight'] ? ' cmp-card--pb' : '' ?>">
    <header class="rank-card__head">
        <h3 class="rank-card__event"><?= $e($race['label']) ?></h3>
        <?php if ($swim['is_pb'] && $previous !== null && !$race['cross_course']) : ?>
            <span class="fact fact--pb">PB</span>
        <?php elseif ($previous === null || $race['cross_course']) : ?>
            <span class="fact fact--quiet"><?= $t('cmp.first') ?></span>
        <?php endif; ?>
    </header>

    <?php if ($previous !== null) : ?>
        <p class="cmp-delta is-prev">
            <?php if ($race['cross_course']) : ?>
                <?php if ($race['highlight']) : ?>
                    <strong class="cmp-delta__gain"><?= $withBigNumber('cmp.faster_long', (int) $previous['time_cs'] - (int) $swim['time_cs']) ?></strong>
                <?php else : ?>
                    <span class="cmp-delta__quiet"><?= $t('cmp.other_course') ?></span>
                <?php endif; ?>
            <?php elseif ($swim['delta_cs'] < 0) : ?>
                <strong class="cmp-delta__gain"><?= $withBigNumber('cmp.faster', -(int) $swim['delta_cs']) ?></strong>
            <?php elseif ($swim['delta_cs'] === 0) : ?>
                <span class="cmp-delta__quiet"><?= $t('cmp.same') ?></span>
            <?php else : ?>
                <span class="cmp-delta__quiet time"><?= $t('cmp.slower', SwimTime::formatDelta((int) $swim['delta_cs'])) ?></span>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <div class="cmp-times">
        <?php if ($previous !== null) : ?>
            <span class="cmp-times__item cmp-times__item--prev is-prev">
                <span class="cmp-times__label"><?= $race['cross_course'] ? $t('cmp.prev_course', (string) $previous['course']) : $t('cmp.prev') ?></span>
                <span class="cmp-times__time time"><?= $e(SwimTime::format((int) $previous['time_cs'])) ?></span>
            </span>
            <span class="cmp-times__arrow is-prev" aria-hidden="true">→</span>
        <?php endif; ?>
        <span class="cmp-times__item">
            <span class="cmp-times__label"><?= $t('cmp.now') ?></span>
            <span class="cmp-times__time time"><?= $e(SwimTime::format((int) $swim['time_cs'])) ?></span>
        </span>
    </div>

    <?php if ($previous !== null) : ?>
        <p class="cmp-card__when is-prev"><?= $t('cmp.prev_when', $previous['date'], $previous['meet_name']) ?></p>
    <?php endif; ?>
</article>
