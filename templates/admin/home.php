<?php

declare(strict_types=1);

use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var bool $fetchRunning */
/** @var array<string, mixed>|null $fetchStatus */
/** @var list<array<string, mixed>> $imports */
/** @var list<array<string, mixed>> $meets */
/** @var int $pendingMerges */
/** @var int $unreadFeedback 未読のご意見の数 */
/** @var list<array<string, mixed>> $unproven 出典の証拠が無い大会 */
/** @var array{role: 'sender'|'receiver', at: ?int, ok: bool}|null $sync 大会データの同期（VM → 本番）の様子 */
/** @var array{type: string, message: string}|null $flash */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

$toronto = new DateTimeZone('America/Toronto');

/*
 * いちばん上の「状況」。開いてすぐ、手を打つ必要があるかが分かるように、5 つをまとめて出す。
 * 印は色だけに頼らず、記号（✓ / ! / …）と読み上げ用の文字でも伝える。
 *   ok: 問題なし / warn: 見てほしい / busy: 動いている最中 / todo: たまっている作業（急ぎではない）
 */
$tiles = [];

// 前回の取得
$fetchTile = ['label' => Lang::t('admin.st_fetch'), 'href' => $view->url('admin.fetch')];
if ($fetchRunning) {
    $fetchTile += ['value' => Lang::t('admin.st_fetch_running'), 'state' => 'busy'];
} elseif ($fetchStatus === null) {
    $fetchTile += ['value' => Lang::t('admin.st_never'), 'state' => 'warn'];
} elseif (($fetchStatus['state'] ?? '') === 'failed') {
    $fetchTile += ['value' => Lang::t('admin.status.failed'), 'state' => 'warn'];
} else {
    $finished = (string) ($fetchStatus['finished_at'] ?? '');
    try {
        $value = $finished === '' ? '–' : (new DateTimeImmutable($finished))->setTimezone($toronto)->format('n/j H:i');
    } catch (Exception) {
        $value = $finished;
    }
    $fetchTile += ['value' => $value, 'state' => 'ok'];
}
$tiles[] = $fetchTile;

// 大会データの同期（VM では「本番へ運べたか」、本番では「VM から受け取れたか」）
if ($sync !== null) {
    $at = $sync['at'] === null ? Lang::t('admin.st_never') : (new DateTimeImmutable('@' . $sync['at']))->setTimezone($toronto)->format('n/j H:i');
    $tiles[] = [
        'label' => Lang::t($sync['role'] === 'sender' ? 'admin.st_sync_out' : 'admin.st_sync_in'),
        'value' => $sync['ok'] ? $at : Lang::t('admin.st_sync_failed'),
        'state' => $sync['ok'] ? 'ok' : 'warn',
        'href' => null,
    ];
}

$tiles[] = [
    'label' => Lang::t('admin.st_feedback'),
    'value' => Lang::t('admin.st_count', $unreadFeedback),
    'state' => $unreadFeedback > 0 ? 'warn' : 'ok',
    'href' => $view->url('admin.feedback'),
];
$tiles[] = [
    'label' => Lang::t('admin.st_merges'),
    'value' => Lang::t('admin.st_count', $pendingMerges),
    'state' => $pendingMerges > 0 ? 'todo' : 'ok',
    'href' => $view->url('admin.merges'),
];
$tiles[] = [
    'label' => Lang::t('admin.st_evidence'),
    'value' => Lang::t('admin.st_count', count($unproven)),
    'state' => $unproven !== [] ? 'warn' : 'ok',
    'href' => $unproven !== [] ? '#evidence' : null,
];

$marks = ['ok' => '✓', 'warn' => '!', 'busy' => '…', 'todo' => '•'];

$statusLabel = static fn (string $s): string => in_array($s, ['uploaded', 'extracted', 'parsed', 'committed', 'failed', 'discarded'], true)
    ? Lang::t('admin.status.' . $s)
    : $s;
?>
<h1 class="page-title"><?= $t('admin.title') ?></h1>

<?php if ($flash !== null) : ?>
    <p class="alert alert--<?= $e($flash['type']) ?>" role="alert"><?= $e($flash['message']) ?></p>
<?php endif; ?>

<section class="status-grid" aria-label="<?= $t('admin.status_title') ?>">
    <?php foreach ($tiles as $tile) : ?>
        <?php $tag = $tile['href'] !== null ? 'a' : 'div'; ?>
        <<?= $tag ?> class="status-tile status-tile--<?= $e($tile['state']) ?>"<?= $tile['href'] !== null ? ' href="' . $e($tile['href']) . '"' : '' ?>>
            <span class="status-tile__mark" aria-hidden="true"><?= $marks[$tile['state']] ?></span>
            <span class="status-tile__label"><?= $e($tile['label']) ?></span>
            <span class="status-tile__value time"><?= $e($tile['value']) ?></span>
            <?php if ($tile['state'] === 'warn') : ?><span class="sr-only"><?= $t('admin.st_attention') ?></span><?php endif; ?>
            <?php if ($tile['state'] === 'ok') : ?><span class="sr-only"><?= $t('admin.st_ok') ?></span><?php endif; ?>
        </<?= $tag ?>>
    <?php endforeach; ?>
</section>

<section class="panel panel--highlight">
    <h2 class="panel__title"><?= $t('fetch.title') ?></h2>
    <p class="panel__note"><?= $t('fetch.note') ?></p>
    <?= $view->partial('admin/_fetch-summary', ['status' => $fetchStatus, 'running' => $fetchRunning]) ?>
    <?php if ($fetchRunning) : ?>
        <a class="button" href="<?= $view->url('admin.fetch') ?>"><?= $t('fetch.see_progress') ?></a>
    <?php else : ?>
        <form method="post" action="<?= $view->url('admin.fetch.start') ?>">
            <?= DropTime\Http\Csrf::field() ?>
            <button type="submit" class="button"><?= $t('fetch.button') ?></button>
        </form>
        <?php if ($fetchStatus !== null) : ?>
            <p class="panel__note"><a href="<?= $view->url('admin.fetch') ?>"><?= $t('fetch.see_log') ?></a></p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($unproven !== []) : ?>
    <section class="panel panel--highlight" id="evidence">
        <h2 class="panel__title"><?= $t('admin.evidence_title') ?></h2>
        <p class="panel__note"><?= $t('admin.evidence_note') ?></p>
        <ul>
            <?php foreach ($unproven as $meet) : ?>
                <li><?= $e($meet['name']) ?> <span class="time">(<?= $e($meet['start_date']) ?>)</span></li>
            <?php endforeach; ?>
        </ul>
        <?php // 証拠はヘッドレスのブラウザで撮るので、VM でしか動かない。携帯からはコマンドを写して使う。 ?>
        <p class="panel__note"><?= $t('admin.evidence_vm') ?></p>
        <?php foreach (['php bin/capture-source.php --all-meets', 'php bin/capture-source.php --swimmer-pages "Doe, Jane"'] as $command) : ?>
            <div class="copy-row" data-copy>
                <pre class="pre copy-row__text" data-copy-source><?= $e($command) ?></pre>
                <button type="button" class="button button--quiet button--small" data-copy-button
                    data-text-done="<?= $t('settings.copied') ?>" hidden><?= $t('settings.copy') ?></button>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<section class="panel">
    <h2 class="panel__title"><?= $t('admin.upload_title') ?></h2>
    <p class="panel__note"><?= $t('admin.upload_note') ?></p>
    <form method="post" action="<?= $view->url('admin.imports.upload') ?>" enctype="multipart/form-data">
        <?= DropTime\Http\Csrf::field() ?>
        <label class="field">
            <span class="field__label"><?= $t('admin.upload_label') ?></span>
            <input class="field__input" type="file" name="file" accept=".pdf,.htm,.html,application/pdf,text/html" required>
        </label>
        <button type="submit" class="button"><?= $t('admin.upload_button') ?></button>
    </form>
</section>

<?php // 履歴と大会の一覧は長いので、畳んでおく（開くと全部出る）。 ?>
<details class="panel fold">
    <summary class="fold__summary">
        <h2 class="panel__title fold__title"><?= $t('admin.imports_title') ?></h2>
        <span class="fold__count time"><?= $t('admin.st_count', count($imports)) ?></span>
        <span class="shape__chev" aria-hidden="true"></span>
    </summary>
    <?php if ($imports === []) : ?>
        <p class="empty"><?= $t('admin.imports_none') ?></p>
    <?php else : ?>
        <?php // 表だと携帯で横にはみ出して大会名が読めないので、1 件を 1 枚の札にする。 ?>
        <ul class="import-list">
            <?php foreach ($imports as $row) : ?>
                <li>
                    <a class="import-card" href="<?= $view->url('admin.imports.show', ['import' => (int) $row['id']]) ?>">
                        <span class="import-card__top">
                            <span class="import-card__id time">#<?= $e($row['id']) ?></span>
                            <span class="badge badge--<?= $e($row['status']) ?>"><?= $e($statusLabel((string) $row['status'])) ?></span>
                            <span class="import-card__when time"><?= $e(DropTime\Support\Clock::toLocal((string) $row['uploaded_at'])->format('Y-m-d H:i')) ?></span>
                        </span>
                        <span class="import-card__meet"><?= $e($row['meet_name'] ?? '—') ?></span>
                        <span class="import-card__file"><?= $e($row['original_name']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</details>

<details class="panel fold">
    <summary class="fold__summary">
        <h2 class="panel__title fold__title"><?= $t('admin.meets_title') ?></h2>
        <span class="fold__count time"><?= $t('admin.st_count', count($meets)) ?></span>
        <span class="shape__chev" aria-hidden="true"></span>
    </summary>
    <?php if ($meets === []) : ?>
        <p class="empty"><?= $t('common.no_meets') ?></p>
    <?php else : ?>
        <ul class="list">
            <?php foreach ($meets as $meet) : ?>
                <li class="list__item">
                    <span><?= $e($meet['name']) ?></span>
                    <span class="list__meta time"><?= $e($meet['start_date']) ?> ・ <?= $e($meet['course']) ?> ・ <?= $t('admin.meets_events', (int) $meet['event_count']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</details>
