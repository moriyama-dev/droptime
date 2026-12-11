<?php

declare(strict_types=1);

/**
 * ダウンロード済みの Hy-Tek 結果一式を取り込みキューに載せる。
 *
 *   php bin/import-hytek.php <大会ディレクトリ・HTML・PDF ファイル> [--source <URL>]
 *   php bin/import-hytek.php --commit <取り込み番号>   読み取った内容を確かめたあと、DB に投入する
 *
 * --source には結果の取得元 URL（速報サイトの大会ページ）を渡す。
 * 投入時に meets.source_file に記録され、大会ページに出典として表示される。
 *
 * 大会ディレクトリ = 速報サイトから保存したイベントページ (*.htm) の入った
 * フォルダ。各ページの <pre> テキストを 1 つの HTML にまとめ、Web の
 * アップロードと同じ経路（保存 → テキスト化 → パース）に流す。
 * 1 回目は DB に投入しない。読み取った件数と大会を出すので、人が確かめてから
 * --commit で投入する（指示書 3.3 の「確かめてから投入」を CLI で守る）。
 *
 * 大会データの正は常時起動 VM なので、このスクリプトもそこで動かす（本番の管理画面の確認画面は 2026-12-11 に外した）。
 * 速報サイトからの自動取得は bin/fetch-latest.php（常時起動 VM の cron）が行う。
 * こちらは人が手で集めたファイルを取り込むための経路。
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/src/bootstrap.php';

use DropTime\Db\Database;
use DropTime\Domain\Course;
use DropTime\Import\HyTekBundle;
use DropTime\Import\ImportException;
use DropTime\Import\ImportRepository;
use DropTime\Import\ImportService;
use DropTime\Import\UploadValidator;
use DropTime\Support\Config;

$path = '';
$sourceUrl = null;
$arguments = array_slice($argv, 1);

if (($arguments[0] ?? '') === '--commit') {
    exit(commitImport((int) ($arguments[1] ?? 0)));
}

for ($i = 0; $i < count($arguments); $i++) {
    if ($arguments[$i] === '--source') {
        $sourceUrl = $arguments[$i + 1] ?? null;
        $i++;
    } elseif ($path === '') {
        $path = $arguments[$i];
    }
}

if ($path === '' || (!is_dir($path) && !is_file($path))) {
    fwrite(STDERR, "使い方: php bin/import-hytek.php <大会ディレクトリ | HTML・PDF ファイル> [--source <URL>]\n       php bin/import-hytek.php --commit <取り込み番号>\n");
    exit(1);
}

Config::load(APP_ROOT . '/config/config.php');
date_default_timezone_set(Config::instance()->string('app.timezone', 'America/Toronto'));

// ── 対象ファイルを集めて 1 つの HTML にまとめる ──────────────────
if (is_file($path)) {
    $files = [$path];
    $label = basename($path);
} else {
    $files = HyTekBundle::pagesIn($path);
    $label = basename(rtrim($path, '/')) . '.html';
}

if ($files === []) {
    fwrite(STDERR, "対象の .htm ファイルがありません。\n");
    exit(1);
}

// PDF（ヒートシート・結果の PDF）は、まとめずにそのまま流す（以前の管理画面のアップロードと同じ）。
if (is_file($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf') {
    $combined = (string) file_get_contents($path);
    $skipped = 0;
} else {
    $bundle = HyTekBundle::combine($files);
    $combined = $bundle['html'];
    $skipped = $bundle['skipped'];
}

$temporary = tempnam(sys_get_temp_dir(), 'hytek');

if ($temporary === false || file_put_contents($temporary, $combined) === false) {
    fwrite(STDERR, "一時ファイルを作れませんでした。\n");
    exit(1);
}

// ── 通常のアップロード経路に流す ─────────────────────────────────
try {
    $uploaded = (new UploadValidator())->inspect($temporary, $label);
    $db = Database::instance();
    $id = ImportService::create($db)->receive($uploaded);
} finally {
    @unlink($temporary);
}

$repository = new ImportRepository(Database::instance());

if (is_string($sourceUrl) && $sourceUrl !== '') {
    $repository->mergeSummary($id, ['source_url' => $sourceUrl]);
}

$row = $repository->find($id);
$summary = $row !== null ? ImportRepository::summaryOf($row) : [];
$counts = is_array($summary['counts'] ?? null) ? $summary['counts'] : [];

printf("取り込み #%d を作成しました（%d ページ、スキップ %d）。状態: %s\n", $id, count($files) - $skipped, $skipped, $row['status'] ?? '?');

if ($counts !== []) {
    printf(
        "  認識: 種目 %d / エントリー %d / 結果 %d / スプリット %d / 選手 %d / 未認識行 %d\n",
        $counts['events'] ?? 0,
        $counts['entries'] ?? 0,
        $counts['results'] ?? 0,
        $counts['splits'] ?? 0,
        $counts['swimmers'] ?? 0,
        $summary['unrecognized_total'] ?? 0
    );
}

if (isset($summary['meet']['name'])) {
    printf("  大会: %s（%s〜）\n", $summary['meet']['name'], $summary['meet']['start_date'] ?? '?');
}

if (($row['status'] ?? '') === 'failed') {
    printf("  失敗理由: %s\n", $summary['error'] ?? '不明');
    exit(1);
}

echo "内容を確かめてから、次で投入してください:\n";
printf("  php bin/import-hytek.php --commit %d\n", $id);

/**
 * 読み取り済みの取り込みを、読み取った大会の情報で投入する。
 * 大会名・開始日・コースが読み取れていなければ投入しない（間違った大会に入れないため）。
 */
function commitImport(int $id): int
{
    Config::load(APP_ROOT . '/config/config.php');
    date_default_timezone_set(Config::instance()->string('app.timezone', 'America/Toronto'));

    $db = Database::instance();
    $row = (new ImportRepository($db))->find($id);

    if ($id <= 0 || $row === null) {
        fwrite(STDERR, "取り込み #{$id} が見つかりません。\n");

        return 1;
    }

    $summary = ImportRepository::summaryOf($row);
    $parsed = is_array($summary['meet'] ?? null) ? $summary['meet'] : [];
    $meet = [];

    foreach (['name', 'start_date', 'end_date', 'course', 'host', 'venue'] as $key) {
        $meet[$key] = trim((string) ($parsed[$key] ?? ''));
    }

    $problems = [];

    if ($meet['name'] === '') {
        $problems[] = '大会名';
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $meet['start_date']) !== 1) {
        $problems[] = '開始日';
    }

    if ($meet['end_date'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $meet['end_date']) !== 1) {
        $problems[] = '終了日';
    }

    if (Course::tryFrom($meet['course']) === null) {
        $problems[] = 'コース';
    }

    if ($problems !== []) {
        fwrite(STDERR, '読み取れなかった項目があるため投入しません: ' . implode('・', $problems) . "\n");

        return 1;
    }

    try {
        $stats = ImportService::create($db)->commit($id, $meet);
    } catch (ImportException $e) {
        fwrite(STDERR, 'エラー: ' . $e->getMessage() . "\n");

        return 1;
    }

    printf(
        "取り込み #%d を投入しました（%s）: 種目 %d / エントリー %d / 結果 %d\n",
        $id,
        $meet['name'],
        $stats['events'],
        $stats['entries'],
        $stats['results']
    );

    return 0;
}
