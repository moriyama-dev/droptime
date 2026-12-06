<?php

declare(strict_types=1);

use DropTime\Evidence\EvidenceStore;
use DropTime\Support\Config;
use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var list<array{meet: array<string, mixed>, captures: list<array<string, mixed>>}> $groups */
/** @var list<array<string, mixed>> $other */
/** @var array<string, mixed> $ledger */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));
$tz = Config::instance()->string('app.timezone', 'America/Toronto');

$row = static function (array $capture) use ($e, $t, $view, $tz): string {
    $isOriginals = ($capture['kind'] ?? '') === 'originals';
    $status = $capture['http']['status'] ?? null;
    $thumb = $isOriginals ? '' : '<img class="source-row__thumb" loading="lazy" alt="" src="'
        . $e($view->url('sources.file', ['capture' => (string) $capture['id']]) . '?name=thumb.png') . '">';
    $badge = $isOriginals
        ? '<span class="badge">' . $t('src.originals_badge', count((array) $capture['files'])) . '</span>'
        : '<span class="badge badge--ok">HTTP ' . $e($status) . ' · ' . $t('src.no_login') . '</span>';

    return '<li><a class="source-row" href="' . $view->url('sources.show', ['capture' => (string) $capture['id']]) . '">'
        . $thumb
        . '<span class="source-row__body">'
        . '<span class="source-row__url">' . $e(preg_replace('#^https?://#', '', (string) $capture['url'])) . '</span>'
        . '<span class="source-row__meta">' . $badge . ' <span class="time">' . $e(EvidenceStore::localTime((string) $capture['captured_at'], $tz)) . '</span></span>'
        . '</span></a></li>';
};

/**
 * 同じ URL を何度も保存していると、同じ行が保存した回数だけ並んで、ページがとても長くなる。
 * URL ごとに、いちばん新しい 1 件だけを見せ、残りは「他 N 回の保存」に畳む（開けば全部出る。消してはいない）。
 *
 * @param list<array<string, mixed>> $captures
 */
$list = static function (array $captures) use ($row, $t): string {
    $byUrl = [];

    foreach ($captures as $capture) {
        $byUrl[($capture['kind'] ?? '') . '|' . (string) $capture['url']][] = $capture;
    }

    $html = '<ul class="source-list">';

    foreach ($byUrl as $same) {
        // 同じ URL の中は、新しい保存を先に。
        usort($same, static fn (array $x, array $y): int => strcmp((string) $y['captured_at'], (string) $x['captured_at']));
        $latest = array_shift($same);

        if ($same === []) {
            $html .= $row($latest);
            continue;
        }

        // <li> の中に、最新の 1 件と、畳んだ残りを入れる。
        $html .= substr($row($latest), 0, -5)
            . '<details class="source-more"><summary class="source-more__summary">' . $t('src.more', count($same)) . '</summary>'
            . '<ul class="source-list">' . implode('', array_map($row, $same)) . '</ul></details></li>';
    }

    return $html . '</ul>';
};
?>
<h1 class="page-title"><?= $t('src.title') ?></h1>

<p class="lead"><?= $t('src.lead') ?></p>

<div class="verify-box<?= $ledger['ok'] ? ' verify-box--ok' : ' verify-box--ng' ?>">
    <strong><?= $ledger['ok'] ? $t('src.ledger_ok', (int) $ledger['entries']) : $t('src.ledger_ng', (int) $ledger['broken_at']) ?></strong>
    <span><?= $t('src.ledger_body') ?></span>
</div>

<?php // 大会ごとに畳む（保存した URL が多く、全部開くととても長い）。いちばん上の大会だけ、最初から開いておく。 ?>
<?php foreach ($groups as $index => $group) : ?>
    <details class="panel fold source-meet"<?= $index === 0 ? ' open' : '' ?>>
        <summary class="fold__summary">
            <span class="fold__title source-meet__title">
                <span class="source-meet__name"><?= $e($group['meet']['name']) ?></span>
                <span class="section-head__meta time"><?= $e($group['meet']['start_date']) ?></span>
            </span>
            <span class="fold__count time"><?= $t('admin.st_count', count($group['captures'])) ?></span>
            <span class="shape__chev" aria-hidden="true"></span>
        </summary>
        <?php if (!empty($group['meet']['source_file'])) : ?>
            <p class="footnote"><?= $t('meet.source') ?>: <span class="mono"><?= $e($group['meet']['source_file']) ?></span></p>
        <?php endif; ?>
        <?php if ($group['captures'] === []) : ?>
            <p class="empty"><?= $t('src.none_for_meet') ?></p>
        <?php else : ?>
            <?= $list($group['captures']) ?>
        <?php endif; ?>
    </details>
<?php endforeach; ?>

<?php if ($other !== []) : ?>
    <section class="section">
        <h2 class="section__title"><?= $t('src.other') ?></h2>
        <?= $list($other) ?>
    </section>
<?php endif; ?>

<p class="footnote"><?= $t('src.how') ?></p>
