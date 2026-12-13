<?php

declare(strict_types=1);

use DropTime\Domain\EventTitle;
use DropTime\Domain\SwimTime;
use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var list<array<string, mixed>> $favoriteSwimmers */
/** @var list<array{meet: array<string, mixed>, entries: list<array<string, mixed>>, is_today: bool, latest: ?array<string, mixed>}> $meetGroups */
/** @var list<array<string, mixed>> $todayWindows */
/** @var string $vapidPublic */
/** @var bool $isAdmin */
/** @var ?string $testNow 管理者のテスト時刻（設定しているときだけ） */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

// カウントダウンの大きな文字。
$countdown = static function (array $live) use ($t): string {
    return match (true) {
        $live['status'] === 'done' => $t('home.cd_done'),
        $live['status'] === 'running' => $t('home.cd_running'),
        $live['minutes'] <= 5 => $t('home.cd_soon'),
        $live['minutes'] >= 60 => $t('home.cd_hours', intdiv($live['minutes'], 60), $live['minutes'] % 60),
        default => $t('home.cd_minutes', $live['minutes']),
    };
};
?>
<?php if (($testNow ?? null) !== null) : ?>
    <?php // 管理者のテスト時刻で表示している印。本当の時刻と取り違えないよう、いちばん上に出す。 ?>
    <form class="alert alert--info test-clock" method="post" action="<?= $view->url('admin.tools.clock') ?>">
        <?= DropTime\Http\Csrf::field() ?>
        <input type="hidden" name="back" value="home">
        <span><?= $t('tools.clock_active', substr((string) $testNow, 0, 16)) ?></span>
        <button type="submit" class="button button--quiet button--small" name="clear" value="1"><?= $t('tools.clock_clear') ?></button>
        <a class="button button--quiet button--small" href="<?= $view->url('admin.tools') ?>"><?= $t('tools.title') ?></a>
    </form>
<?php endif; ?>
<?php if ($todayWindows !== []) : ?>
    <?= $view->partial('parent/_today-window', ['todayWindows' => $todayWindows]) ?>
<?php endif; ?>

<h1 class="page-title"><?= $t('home.title') ?></h1>

<?php // お気に入りが 0 人のときは、ここへ来ずにお気に入りの画面へ送られる（HomeController）。 ?>
<?php if ($meetGroups === []) : ?>
    <p class="empty"><?= $t('home.no_upcoming') ?></p>
<?php else : ?>
    <?php foreach ($meetGroups as $group) : ?>
        <section class="meet-block">
            <h2 class="meet-block__title">
                <a href="<?= $view->url('meets.show', ['meet' => (int) $group['meet']['id']]) ?>"><?= $e($group['meet']['name']) ?></a>
            </h2>
            <?php if ($group['is_today']) : ?>
                <p class="live-status">
                    <span class="live-status__badge"><?= $t('home.live_badge') ?></span>
                    <?php if ($group['latest'] !== null) : ?>
                        <?= $t('home.live_latest', $group['latest']['event_number'], $group['latest']['time']) ?>
                    <?php else : ?>
                        <?= $t('home.live_waiting') ?>
                    <?php endif; ?>
                    <span class="live-status__note"><?= $t('home.live_refresh') ?></span>
                </p>
            <?php endif; ?>
            <p class="meet-block__meta">
                <span class="time"><?= $e($group['meet']['start_date']) ?></span>
                <?php if (!empty($group['meet']['end_date']) && $group['meet']['end_date'] !== $group['meet']['start_date']) : ?>
                    〜 <span class="time"><?= $e($group['meet']['end_date']) ?></span>
                <?php endif; ?>
                <?php if (!empty($group['meet']['venue'])) : ?>
                    ・ <?= $e($group['meet']['venue']) ?>
                <?php endif; ?>
            </p>
            <ol class="race-list">
                <?php foreach ($group['entries'] as $entry) : ?>
                    <?php $live = $entry['live'] ?? null; $showCountdown = $live !== null && $live['is_today']; ?>
                    <li>
                        <a class="race-card<?= $showCountdown ? ' race-card--live race-card--' . $e($live['status']) : '' ?>" href="<?= $view->url('meets.event', ['meet' => (int) $group['meet']['id'], 'event' => (int) $entry['event_id']]) ?>">
                            <?php if ($showCountdown) : ?>
                                <?php
                                $done = (int) $live['session_done'];
                                $percent = $live['status'] === 'done' ? 100 : max(4, (int) round(100 * $done / ($done + (int) $live['events_before'] + 1)));
                                ?>
                                <div class="countdown">
                                    <span class="countdown__big"><?= $countdown($live) ?></span>
                                    <?php if ($live['status'] === 'done') : ?>
                                        <?php
                                        $result = $entry['result'] ?? null;
                                        $swum = $result !== null && $result['status'] === 'OK' && $result['final_time_cs'] !== null ? (int) $result['final_time_cs'] : null;
                                        $seed = !$entry['seed_is_ntime'] && $entry['seed_time_cs'] !== null ? (int) $entry['seed_time_cs'] : null;
                                        ?>
                                        <?php if ($swum !== null) : ?>
                                            <span class="countdown__result">
                                                <span class="countdown__result-label"><?= $t('home.cd_result') ?></span>
                                                <span class="countdown__result-time time"><?= $e(SwimTime::format($swum)) ?></span>
                                                <?php if ($result['place'] !== null) : ?>
                                                    <span class="countdown__result-place"><?= $t('common.place', (int) $result['place']) ?></span>
                                                <?php endif; ?>
                                            </span>
                                            <?php
                                            // 前回の同じ種目（同じ距離・泳法・プール）との比較。成績タブの ① と同じ計算（LatestComparison）。
                                            $compare = $entry['compare'] ?? null;
                                            $gap = $compare['gap_cs'] ?? null;
                                            ?>
                                            <?php if ($gap !== null) : ?>
                                                <span class="race-compare">
                                                    <span class="race-compare__head">
                                                        <?php if ($gap > 0) : ?>
                                                            <span class="race-compare__gain"><?= $t('home.cd_vs_prev') ?> <?= $t('cmp.faster', SwimTime::formatGap((int) $gap)) ?></span>
                                                        <?php elseif ($gap === 0) : ?>
                                                            <span class="race-compare__quiet"><?= $t('cmp.same') ?></span>
                                                        <?php else : ?>
                                                            <span class="race-compare__quiet time"><?= $t('cmp.slower', SwimTime::formatDelta(-(int) $gap)) ?></span>
                                                        <?php endif; ?>
                                                        <?php if ($compare['swim']['is_pb']) : ?>
                                                            <span class="fact fact--pb">PB</span>
                                                        <?php endif; ?>
                                                    </span>
                                                    <span class="race-compare__scale" aria-hidden="true">
                                                        <span><?= $t('cmp.scale_slower') ?></span><span><?= $t('cmp.prev') ?></span><span><?= $t('cmp.scale_faster') ?></span>
                                                    </span>
                                                    <?= DropTime\Chart\GapBarSvg::render((int) $gap, (float) $compare['gap_scale']) ?>
                                                    <span class="race-compare__times">
                                                        <?= $t('cmp.prev') ?> <span class="time"><?= $e(SwimTime::format((int) $compare['previous']['time_cs'])) ?></span>
                                                        → <?= $t('cmp.now') ?> <strong class="time"><?= $e(SwimTime::format($swum)) ?></strong>
                                                    </span>
                                                    <span class="race-compare__when"><?= $t('cmp.prev_when', $compare['previous']['held_on'] ?? $compare['previous']['date'], $compare['previous']['meet_name']) ?></span>
                                                </span>
                                            <?php elseif ($compare !== null && $compare['previous'] === null) : ?>
                                                <span class="race-compare__first"><?= $t('cmp.first') ?></span>
                                            <?php elseif ($seed !== null && $swum < $seed) : ?>
                                                <span class="countdown__drop"><?= $t('home.cd_vs_seed') ?> <?= $t('cmp.faster', ltrim(SwimTime::formatDelta($swum - $seed), '-')) ?></span>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <span class="countdown__sub countdown__waiting"><?= $t('home.cd_waiting_result') ?></span>
                                        <?php endif; ?>
                                        <span class="countdown__sub"><?= $t('home.cd_done_at', $live['time']) ?></span>
                                    <?php elseif ($live['status'] === 'upcoming' && !empty($live['official'])) : ?>
                                        <span class="countdown__sub"><?= $t('home.cd_official_at', $live['time']) ?></span>
                                    <?php elseif ($live['status'] === 'upcoming') : ?>
                                        <span class="countdown__sub">
                                            <?= $t('home.cd_at', $live['time']) ?> ・
                                            <?= $live['events_before'] === 0 ? $t('home.cd_next') : $t('home.cd_events_before', (int) $live['events_before']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <svg class="countdown__bar" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                        <rect class="countdown__track" x="0" y="0" width="100" height="6" rx="3"></rect>
                                        <rect class="countdown__fill" x="0" y="0" width="<?= $percent ?>" height="6" rx="3"></rect>
                                    </svg>
                                </div>
                            <?php endif; ?>
                            <div class="race-card__when">
                                <?php if ($entry['schedule'] !== null) : ?>
                                    <span class="race-card__time time"><?= $e($entry['schedule']['time']) ?></span>
                                    <?php if ($live !== null && !$live['is_today']) : ?>
                                        <span class="race-card__tag"><?= $e(ltrim(substr((string) $live['date'], 5, 2), '0') . '/' . ltrim(substr((string) $live['date'], 8, 2), '0')) ?></span>
                                    <?php else : ?>
                                        <span class="race-card__tag"><?= $entry['schedule']['estimated'] ? $t('common.estimated') : $t('common.scheduled') ?></span>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span class="race-card__time time">--:--</span>
                                <?php endif; ?>
                            </div>
                            <div class="race-card__body">
                                <span class="race-card__swimmer"><?= $e($entry['swimmer_name']) ?></span>
                                <span class="race-card__event"><?= $e(EventTitle::withNumber($entry)) ?></span>
                                <span class="race-card__seed">
                                    <?php if ($entry['seed_is_ntime']) : ?>
                                        <?= $t('common.seed_none') ?>
                                    <?php elseif ($entry['seed_time_cs'] !== null) : ?>
                                        <?= $t('common.seed') ?> <span class="time"><?= $e(SwimTime::format((int) $entry['seed_time_cs'])) ?></span>
                                    <?php endif; ?>
                                </span>
                                <?php if ($live !== null && $live['status'] !== 'done') : ?>
                                    <?php if (!empty($live['official'])) : ?>
                                        <span class="race-card__basis race-card__basis--measured"><?= $t('home.basis_official') ?></span>
                                    <?php elseif ((int) $live['measured'] > 0) : ?>
                                        <span class="race-card__basis race-card__basis--measured"><?= $t(!empty($live['measured_series']) ? 'home.basis_measured_series' : 'home.basis_measured', (int) $live['measured']) ?></span>
                                    <?php else : ?>
                                        <span class="race-card__basis"><?= $t('home.basis_formula') ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div class="race-card__place">
                                <?php if ($entry['heat'] !== null) : ?>
                                    <span class="race-card__heat"><span class="race-card__label"><?= $t('common.heat') ?></span><span class="time"><?= $e($entry['heat']) ?></span></span>
                                <?php endif; ?>
                                <?php if ($entry['lane'] !== null) : ?>
                                    <span class="race-card__lane"><span class="race-card__label"><?= $t('common.lane') ?></span><span class="time"><?= $e($entry['lane']) ?></span></span>
                                <?php endif; ?>
                            </div>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php $planned = array_values(array_filter($group['entries'], static fn (array $entry): bool => ($entry['live'] ?? null) !== null)); ?>
            <?php if ($planned !== []) : ?>
                <p class="footnote"><?= $t(!empty($planned[0]['live']['official']) ? 'home.basis_official_note' : ($planned[0]['live']['venue_known'] ? 'home.basis_note' : 'home.basis_no_venue')) ?></p>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    <p class="footnote"><?= $t('home.footnote') ?></p>
<?php endif; ?>

<?= $view->partial('parent/_app-setup', ['vapidPublic' => $vapidPublic]) ?>

<nav class="footer-nav">
    <a class="footer-nav__link" href="<?= $view->url('sources') ?>"><?= $t('src.title') ?></a>
    <?= $view->partial('_feedback') ?>
    <?php // いつも出す。ホーム画面に追加したアプリにはアドレス欄が無く、ここからしか管理画面に入れないため（入るには管理者の合言葉が要る）。 ?>
    <a class="footer-nav__link" href="<?= $view->url('admin.home') ?>"><?= $t('common.admin_link') ?></a>
</nav>
