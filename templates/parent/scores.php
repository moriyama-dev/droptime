<?php

declare(strict_types=1);

use DropTime\Domain\SwimTime;
use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var array<string, mixed> $swimmer */
/** @var list<array<string, mixed>> $switcher */
/** @var array<string, mixed> $highlights */
/** @var array<string, mixed>|null $latest */
/** @var bool $meetInProgress 直近の大会が今日まだ開催中か */
/** @var array{drops: list<array<string, mixed>>, charts: list<array{shape: array<string, mixed>, open: bool, spark: string, svg: string}>, singles: list<array<string, mixed>>} $history */
/** @var list<array<string, mixed>> $ranking */
/** @var int $clubPeers */
/** @var array{younger: int, older: int} $ageRange */
/** @var array{younger: int, older: int} $clubRange */
/** @var int $maxAgeSpread */
/** @var bool $rangeOpen 年齢の幅の欄を、最初から開いておくか */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

/** 年齢の幅を変えたページの URL。既定（0）の値は付けない。 */
$rangeUrl = static function (array $age, array $club) use ($view, $swimmer): string {
    $query = array_filter([
        'younger' => $age['younger'], 'older' => $age['older'],
        'club_younger' => $club['younger'], 'club_older' => $club['older'],
    ]);

    // range=1 は「幅を変えている途中」の目印。付いていれば、幅の欄を開いたまま出す。
    return $view->url('scores.show', ['swimmer' => (int) $swimmer['id']])
        . '?' . http_build_query($query + ['range' => 1]) . '#ranking-title';
};

/*
 * 上から ① いちばん新しい記録（1 つ前との比較つき）② 種目ごとのこれまで
 * ③ 同じ年齢・同じクラブでの順位、の順に並べる。
 *
 * 比較と順位のカテゴリの ON / OFF は、チェックボックスと CSS の :has() だけで
 * 切り替える（スイッチに JavaScript は使わない）。隠した要素は display: none に
 * なり、もう一度見せたときにアニメーションが最初から再生される。
 */
?>
<h1 class="page-title"><?= $t('nav.scores') ?></h1>

<?= $view->partial('parent/_scores-nav', ['swimmer' => $swimmer, 'switcher' => $switcher, 'active' => 'meets']) ?>

<div class="scores-head">
    <h2 class="scores-head__name"><?= $e($swimmer['full_name']) ?></h2>
    <a class="section-head__link" href="<?= $view->url('swimmers.show', ['swimmer' => (int) $swimmer['id']]) ?>"><?= $t('scores.history_link') ?></a>
</div>

<?php if ($history['charts'] === [] && $history['singles'] === []) : ?>
    <p class="empty"><?= $t('scores.none') ?></p>
<?php else : ?>
<div class="scores-page">

    <?php // ページが長いので、3 つの部分へ飛べるようにする（順位はいちばん下にある）。 ?>
    <nav class="page-jump" aria-label="<?= $t('scores.jump') ?>">
        <?php if ($latest !== null) : ?>
            <a class="page-jump__item" href="#latest-title"><?= $t('scores.latest') ?></a>
        <?php endif; ?>
        <a class="page-jump__item" href="#progress"><?= $t('scores.progress') ?></a>
        <?php if ($ranking !== []) : ?>
            <a class="page-jump__item" href="#ranking-title"><?= $t('rankx.title') ?></a>
        <?php endif; ?>
    </nav>

    <?php
    /*
     * いちばん上の「この大会のまとめ」。自己ベストを 1 つでも出した大会でだけ出す
     *（出ていない大会で「0 / 11」と見せても、やる気にはつながらない）。
     * 輪は、自己ベストだった泳ぎの割合まで伸びる。
     */
    ?>
    <?php if ($latest !== null && $latest['pb_count'] > 0) : ?>
        <?php $raceCount = count($latest['races']); ?>
        <div class="meet-hero rise">
            <svg class="meet-hero__ring" viewBox="0 0 64 64" width="64" height="64" aria-hidden="true" focusable="false">
                <circle class="meet-hero__track" cx="32" cy="32" r="27"/>
                <circle class="meet-hero__fill" cx="32" cy="32" r="27" pathLength="100"
                    stroke-dasharray="<?= (int) round($latest['pb_count'] / $raceCount * 100) ?> 100" transform="rotate(-90 32 32)"/>
                <text class="meet-hero__num" x="32" y="33" text-anchor="middle" dominant-baseline="middle"><?= (int) $latest['pb_count'] ?></text>
            </svg>
            <p class="meet-hero__text">
                <span class="meet-hero__label"><?= $t('scores.meet_pb') ?></span>
                <strong class="meet-hero__value time"><?= $t('scores.meet_pb_of', (int) $latest['pb_count'], $raceCount) ?></strong>
                <?php if ($latest['drop_cs'] > 0) : ?>
                    <span class="meet-hero__drop time"><?= $t('scores.meet_drop', SwimTime::formatGap((int) $latest['drop_cs'])) ?></span>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <!-- ── ① いちばん新しい記録と、その 1 つ前 ─────────────────────── -->
    <?php if ($latest !== null) : ?>
        <section class="section" aria-labelledby="latest-title">
            <div class="section-head">
                <h2 class="section__title" id="latest-title"><?= $t('scores.latest') ?></h2>
                <label class="switch">
                    <input class="switch__input" type="checkbox" id="show-prev" checked>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="switch__label"><?= $t('cmp.toggle') ?></span>
                </label>
            </div>
            <p class="scores-meet">
                <a href="<?= $view->url('meets.show', ['meet' => (int) $latest['meet_id']]) ?>"><?= $e($latest['meet_name']) ?></a>
                <span class="section-head__meta time"><?= $e($latest['date']) ?><?= $latest['end_date'] !== $latest['date'] ? ' – ' . $e(substr($latest['end_date'], 5)) : '' ?></span>
            </p>
            <?php if ($meetInProgress) : ?>
                <p class="meet-live">
                    <span class="meet-live__dot" aria-hidden="true"></span>
                    <span class="meet-live__label"><?= $t('cmp.in_progress') ?></span>
                    <span class="meet-live__count"><?= $t('cmp.done_count', count($latest['races'])) ?></span>
                </p>
            <?php endif; ?>

            <?php
            /*
             * 泳いだ日ごとに見出しを立て、新しい日を上にする。大会中は、泳ぎ終わった種目が
             * 上へ積み上がっていく。1 日だけの大会でも、日付の見出しは出す（いつの泳ぎかがすぐ分かる）。
             */
            ?>
            <?php foreach ($latest['days'] as $day) : ?>
                <h3 class="cmp-day">
                    <?php if ($day['day'] !== null && $latest['end_date'] !== $latest['date']) : ?>
                        <span class="cmp-day__n"><?= $t('cmp.day_n', (int) $day['day']) ?></span>
                    <?php endif; ?>
                    <span class="cmp-day__date time"><?= $e($day['date']) ?></span>
                    <span class="cmp-day__count"><?= $t('cmp.day_count', (int) $day['count']) ?></span>
                </h3>
                <?php foreach ($latest['races'] as $race) : ?>
                    <?php if ($race['swim']['held_on'] === $day['date']) : ?>
                        <?= $view->partial('parent/_cmp-card', ['race' => $race]) ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <!-- ── ② 種目ごとのこれまで ─────────────────────────────────── -->
    <section class="section" aria-labelledby="progress">
        <h2 class="section__title" id="progress"><?= $t('scores.progress') ?></h2>

        <ul class="stat-row stat-row--three rise">
            <li class="stat">
                <span class="stat__value time"><?= $e($highlights['races']) ?></span>
                <span class="stat__label"><?= $t('scores.races') ?></span>
            </li>
            <li class="stat">
                <span class="stat__value time stat__value--good"><?= $e($highlights['pb_count']) ?></span>
                <span class="stat__label"><?= $t('scores.pb_count') ?></span>
            </li>
            <li class="stat">
                <span class="stat__value time stat__value--good"><?= $t('scores.seconds', SwimTime::formatDelta(-(int) $highlights['total_drop_cs'])) ?></span>
                <span class="stat__label"><?= $t('scores.total_drop') ?></span>
            </li>
        </ul>

        <?php if ($history['drops'] !== []) : ?>
            <div class="drop-chart rise">
                <h3 class="shape__title"><?= $t('hist.drops_title') ?></h3>
                <ol class="drop-list">
                    <?php foreach ($history['drops'] as $drop) : ?>
                        <li class="drop-list__row">
                            <span class="drop-list__label"><?= $e($drop['label']) ?></span>
                            <span class="drop-list__bar"><?= $drop['bar'] ?></span>
                            <span class="drop-list__value time"><?= $t('scores.seconds', SwimTime::formatDelta(-(int) $drop['drop_cs'])) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p class="footnote"><?= $t('hist.drops_note') ?></p>
            </div>
        <?php endif; ?>

        <?php // 種目は 1 行ずつに畳んで並べる（<details>。JavaScript なしで開閉する）。開くと折れ線が引かれる。 ?>
        <?php foreach ($history['charts'] as $item) : ?>
            <?php $shape = $item['shape']; ?>
            <details class="shape rise"<?= $item['open'] ? ' open' : '' ?>>
                <summary class="shape__summary">
                    <h3 class="shape__title"><?= $e($shape['label']) ?></h3>
                    <span class="pb-chip">
                        <span class="pb-chip__label"><?= $t('prog.best') ?></span>
                        <span class="time pb-chip__time"><?= $e(SwimTime::format((int) $shape['best']['time_cs'])) ?></span>
                    </span>
                    <span class="shape__chev" aria-hidden="true"></span>
                    <span class="shape__trend">
                        <?= $item['spark'] ?>
                        <?php if ($shape['total_drop_cs'] > 0) : ?>
                            <span class="shape__drop time"><?= $t('prog.total_drop', SwimTime::formatDelta(-(int) $shape['total_drop_cs'])) ?></span>
                        <?php endif; ?>
                    </span>
                </summary>

                <div class="shape__body">
                    <div class="chart-frame"><?= $item['svg'] ?></div>

                    <ul class="swim-log">
                        <?php foreach (array_reverse($shape['swims']) as $swim) : ?>
                            <li class="swim-log__row<?= $swim['is_pb'] ? ' swim-log__row--pb' : '' ?>">
                                <span class="swim-log__date time"><?= $e($swim['date']) ?></span>
                                <span class="swim-log__meet"><?= $e($swim['meet_name']) ?></span>
                                <span class="swim-log__end">
                                    <span class="swim-log__time time"><?= $e(SwimTime::format((int) $swim['time_cs'])) ?></span>
                                    <?php if ($swim['delta_cs'] !== null) : ?>
                                        <span class="swim-log__delta time <?= $swim['delta_cs'] < 0 ? 'swim-log__delta--drop' : 'swim-log__delta--add' ?>">
                                            <?= $e(SwimTime::formatDelta((int) $swim['delta_cs'])) ?>
                                        </span>
                                    <?php else : ?>
                                        <span class="swim-log__delta time"><?= $t('prog.first') ?></span>
                                    <?php endif; ?>
                                    <?php if ($swim['is_pb']) : ?>
                                        <span class="swim-log__pb" title="<?= $t('prog.pb') ?>">PB</span>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </details>
        <?php endforeach; ?>

        <?php if ($history['singles'] !== []) : ?>
            <div class="singles rise">
                <h3 class="shape__title"><?= $t('hist.singles_title') ?></h3>
                <ul class="singles__list">
                    <?php foreach ($history['singles'] as $shape) : ?>
                        <?php $swim = $shape['swims'][0]; ?>
                        <li class="singles__row">
                            <span class="singles__event"><?= $e($shape['label']) ?></span>
                            <span class="singles__time time"><?= $e(SwimTime::format((int) $swim['time_cs'])) ?></span>
                            <span class="singles__date time"><?= $e($swim['date']) ?> · <?= $e($swim['meet_name']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="footnote"><?= $t('hist.singles_note') ?></p>
            </div>
        <?php endif; ?>

        <?php if ($history['charts'] !== []) : ?>
            <p class="footnote"><?= $t('prog.footnote') ?></p>
            <p class="footnote"><?= $t('prog.peer_note') ?></p>
        <?php endif; ?>
    </section>

    <!-- ── ③ 同じ年齢・同じクラブでの順位 ─────────────────────────── -->
    <?php if ($ranking !== []) : ?>
        <section class="section" aria-labelledby="ranking-title">
            <h2 class="section__title" id="ranking-title"><?= $t('rankx.title') ?></h2>

            <div class="switch-row" role="group" aria-label="<?= $t('rankx.categories') ?>">
                <label class="switch">
                    <input class="switch__input" type="checkbox" id="show-age" checked>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="switch__label"><?= $t('rankx.age') ?></span>
                </label>
                <label class="switch">
                    <input class="switch__input" type="checkbox" id="show-club" checked>
                    <span class="switch__track" aria-hidden="true"></span>
                    <span class="switch__label"><?= $t('rankx.club') ?></span>
                </label>
            </div>

            <?php // 年齢の幅は、ふだんは畳んでおく（順位の表がすぐ見えるように）。幅を変えている途中は開いたまま出す。 ?>
            <details class="range-box"<?= $rangeOpen ? ' open' : '' ?>>
                <summary class="range-box__summary">
                    <span class="range-box__title"><?= $t('rankx.range_change') ?></span>
                    <?php if ($ageRange['younger'] + $ageRange['older'] + $clubRange['younger'] + $clubRange['older'] > 0) : ?>
                        <span class="range-box__on"><?= $t('rankx.range_on') ?></span>
                    <?php endif; ?>
                    <span class="shape__chev" aria-hidden="true"></span>
                </summary>
                <div class="range-box__body">
                    <?= $view->partial('parent/_age-range', [
                        'title' => Lang::t('rankx.range'),
                        'younger' => $ageRange['younger'],
                        'older' => $ageRange['older'],
                        'max' => $maxAgeSpread,
                        'url' => static fn (int $y, int $o): string => $rangeUrl(['younger' => $y, 'older' => $o], $clubRange),
                        'class' => 'is-age',
                    ]) ?>
                    <?= $view->partial('parent/_age-range', [
                        'title' => Lang::t('rankx.club_range'),
                        'younger' => $clubRange['younger'],
                        'older' => $clubRange['older'],
                        'max' => $maxAgeSpread,
                        'url' => static fn (int $y, int $o): string => $rangeUrl($ageRange, ['younger' => $y, 'older' => $o]),
                        'class' => 'is-club',
                    ]) ?>
                </div>
            </details>

            <?php if ($highlights['best_peer'] !== null) : ?>
                <p class="rank-best is-age rise">
                    <span class="rank-best__label"><?= $ageRange['younger'] + $ageRange['older'] === 0 ? $t('scores.best_peer') : $t('scores.best_peer_range') ?></span>
                    <span class="rank-best__value time"><?= $t('rank.place_of', (int) $highlights['best_peer']['rank'], (int) $highlights['best_peer']['count']) ?></span>
                    <span class="rank-best__event"><?= $e($highlights['best_peer']['label']) ?></span>
                </p>
            <?php endif; ?>

            <div class="rank-table rise">
                <div class="rank-table__row rank-table__row--head" aria-hidden="true">
                    <span class="rank-table__event"></span>
                    <span class="rank-table__cell is-age"><?= $t('rankx.age') ?></span>
                    <span class="rank-table__cell is-club"><?= $t('rankx.club') ?></span>
                </div>

                <?php foreach ($ranking as $row) : ?>
                    <div class="rank-table__row">
                        <span class="rank-table__event"><?= $e($row['label']) ?></span>

                        <span class="rank-table__cell is-age">
                            <?php if ($row['age'] !== null) : ?>
                                <span class="rank-table__place time"><?= $t('rank.place_of', $row['age']['rank'], $row['age']['count']) ?></span>
                                <?= $row['age']['bar'] ?>
                                <?php if ($row['age']['gap_ahead_cs'] !== null) : ?>
                                    <span class="rank-table__gap time"><?= $t('rank.gap_ahead', SwimTime::formatGap((int) $row['age']['gap_ahead_cs'])) ?></span>
                                <?php endif; ?>
                                <span class="rank-table__sub">
                                    <?php if (!$row['age']['is_peer']) : ?>
                                        <?= $t('rankx.overall') ?>
                                    <?php elseif ($row['age']['age_min'] === $row['age']['age_max']) : ?>
                                        <?= $t('rank.peer_of', (int) $row['age']['age']) ?>
                                    <?php else : ?>
                                        <?= $t('rank.peer_range', $row['age']['age_min'], $row['age']['age_max']) ?>
                                    <?php endif; ?>
                                </span>
                            <?php else : ?>
                                <span class="rank-table__sub"><?= $t('rank.none') ?></span>
                            <?php endif; ?>
                        </span>

                        <span class="rank-table__cell is-club">
                            <?php if ($row['club'] !== null) : ?>
                                <span class="rank-table__place time"><?= $t('rank.place_of', $row['club']['rank'], $row['club']['count']) ?></span>
                                <?= $row['club']['bar'] ?>
                                <?php if ($row['club']['gap_ahead_cs'] !== null) : ?>
                                    <span class="rank-table__gap time"><?= $t('club.gap_above', SwimTime::formatGap((int) $row['club']['gap_ahead_cs'])) ?></span>
                                <?php elseif ($row['club']['rank'] === 1) : ?>
                                    <span class="rank-table__gap rank-table__gap--top"><?= $t('club.top') ?></span>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="rank-table__sub"><?= $t('rankx.club_none') ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>

                <p class="rank-table__off"><?= $t('rankx.all_off') ?></p>
            </div>

            <p class="footnote is-age"><?= $t('rankx.age_note') ?></p>
            <p class="footnote is-club">
                <?= $t('rankx.club_note', $clubPeers) ?>
                <?php $clubQuery = http_build_query(array_filter(['club_younger' => $clubRange['younger'], 'club_older' => $clubRange['older']])); ?>
                <a href="<?= $e($view->url('scores.club', ['swimmer' => (int) $swimmer['id']]) . ($clubQuery === '' ? '' : '?' . $clubQuery)) ?>"><?= $t('rankx.club_link') ?></a>
            </p>
        </section>
    <?php endif; ?>
</div>
<?php endif; ?>
