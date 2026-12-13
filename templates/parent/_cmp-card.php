<?php

declare(strict_types=1);

use DropTime\Chart\GapBarSvg;
use DropTime\Chart\TrendSvg;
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
 *
 * 前回と同じコースで比べられるときは、変化を 3 つの形でも見せる（どれも .is-prev）。
 *   ・変化の棒（GapBarSvg）… 真ん中が前回。速くなれば右へ金色、遅くなれば左へ灰色。
 *     長さはこの大会でいちばん大きく変わった種目を基準にした割合なので、カードどうしで比べられる。
 *   ・前回 / 今回 / 変化 の小さな表 … 数字で確かめたい人向け。変化には割合も添える。
 *   ・この種目のこれまでの折れ線（TrendSvg）… 前回 → 今回の区間だけを太く描く。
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
<?php $swim = $race['swim']; $previous = $race['previous']; $gap = $race['gap_cs'] ?? null; ?>
<article class="cmp-card rise<?= $race['highlight'] ? ' cmp-card--pb' : '' ?>">
    <header class="rank-card__head">
        <h3 class="rank-card__event"><?= $e($race['label']) ?></h3>
        <span class="cmp-card__chips">
            <?php if ($swim['is_live']) : ?>
                <span class="fact fact--live" title="<?= $t('cmp.live_note') ?>"><?= $t('cmp.live') ?></span>
            <?php endif; ?>
            <?php if ($swim['is_pb'] && $previous !== null && !$race['cross_course']) : ?>
                <span class="fact fact--pb">PB</span>
            <?php elseif ($previous === null || $race['cross_course']) : ?>
                <span class="fact fact--quiet"><?= $t('cmp.first') ?></span>
            <?php endif; ?>
        </span>
    </header>
    <?php if ($swim['event_number'] !== '' || $swim['session_time'] !== null) : ?>
        <p class="cmp-card__meta">
            <?php if ($swim['event_number'] !== '') : ?><span><?= $t('cmp.event_no', $swim['event_number']) ?></span><?php endif; ?>
            <?php if ($swim['session_time'] !== null) : ?><span class="time"><?= $t('cmp.session_at', $swim['session_time']) ?></span><?php endif; ?>
        </p>
    <?php endif; ?>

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

    <?php if ($gap !== null) : ?>
        <?php $pct = sprintf('%.1f', abs((float) $race['gap_pct'])); ?>
        <figure class="cmp-gap is-prev">
            <div class="cmp-gap__scale" aria-hidden="true">
                <span><?= $t('cmp.scale_slower') ?></span>
                <span class="cmp-gap__mid"><?= $t('cmp.prev') ?></span>
                <span><?= $t('cmp.scale_faster') ?></span>
            </div>
            <?= GapBarSvg::render((int) $gap, (float) $race['gap_scale']) ?>
            <figcaption class="sr-only">
                <?= $gap > 0 ? $t('cmp.gap_faster', SwimTime::formatGap((int) $gap), $pct)
                    : ($gap < 0 ? $t('cmp.gap_slower', SwimTime::formatGap(-(int) $gap), $pct) : $t('cmp.same')) ?>
            </figcaption>
        </figure>
    <?php endif; ?>

    <table class="cmp-table">
        <thead>
            <tr>
                <?php if ($previous !== null) : ?>
                    <th scope="col" class="is-prev"><?= $race['cross_course'] ? $t('cmp.prev_course', (string) $previous['course']) : $t('cmp.prev') ?></th>
                <?php endif; ?>
                <th scope="col"><?= $t('cmp.now') ?></th>
                <?php if ($gap !== null) : ?>
                    <th scope="col" class="is-prev"><?= $t('cmp.change') ?></th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <tr>
                <?php if ($previous !== null) : ?>
                    <td class="cmp-table__prev time is-prev"><?= $e(SwimTime::format((int) $previous['time_cs'])) ?></td>
                <?php endif; ?>
                <td class="cmp-table__now time"><?= $e(SwimTime::format((int) $swim['time_cs'])) ?></td>
                <?php if ($gap !== null) : ?>
                    <td class="cmp-table__change time is-prev cmp-table__change--<?= $gap > 0 ? 'faster' : ($gap < 0 ? 'slower' : 'same') ?>">
                        <?= $e(SwimTime::formatDelta(-(int) $gap)) ?>
                        <span class="cmp-table__pct"><?= $e(($gap > 0 ? '-' : ($gap < 0 ? '+' : '±')) . $pct . '%') ?></span>
                    </td>
                <?php endif; ?>
            </tr>
        </tbody>
    </table>

    <?php if (count($race['trend'] ?? []) >= 2) : ?>
        <div class="cmp-trend is-prev">
            <p class="cmp-trend__title"><?= $t('cmp.trend_title', count($race['trend'])) ?></p>
            <?= TrendSvg::render($race['trend'], Lang::t('cmp.trend_title', count($race['trend']))) ?>
        </div>
    <?php endif; ?>

    <?php if ($previous !== null) : ?>
        <p class="cmp-card__when is-prev"><?= $t('cmp.prev_when', $previous['held_on'] ?? $previous['date'], $previous['meet_name']) ?></p>
    <?php endif; ?>
</article>
