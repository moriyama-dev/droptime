<?php

declare(strict_types=1);

/**
 * 速報サイトから最新の記録を取りに行き、DB に投入する。
 * 管理画面の「最新の記録を取得」ボタンが裏でこれを起動する（手で実行してもよい）。
 *
 *   php bin/fetch-latest.php                     全大会を確認し、中身が変わった大会を読み直す
 *   php bin/fetch-latest.php --folder 2026hof    その大会フォルダだけ（状態に関係なく）
 *   php bin/fetch-latest.php --no-evidence       出典の証拠（スクショ）を撮らない
 *   php bin/fetch-latest.php --host-live         主催クラブの速報だけを読む（常時起動 VM の cron から 10 分ごと）。
 *                                                今日がその大会の泳ぐ日（セッションの日付）のときだけ動き、
 *                                                無ければ何も書かずに終わる。速報サイトと大会ページは毎時の取得に任せる。
 *
 * 取り込むのは、クラブ（config の fetch.club_code。既定は無く、空なら止まる）の選手が 1 人でも
 * 載っている大会の、結果のページと、まだ泳いでいない種目の Psych Sheet（エントリーとして）。
 * 新しく投入した大会は、そのまま出典の証拠も保存する（ヘッドレス Chrome がある環境だけ）。
 *
 * 続けて、速報サイトに載らない大会のために、主催クラブの大会ページ（config の fetch.host_pages）から
 * 組分け表（Meet Program の PDF）を取り込む（Fetch\HostMeetPages）。大会ページに別の置き場の速報
 * （Hy-Tek の目次）へのリンクがあれば、大会の期間中はそれもヘッドレス Chrome で読んで結果を取り込む。
 * --folder のときはどちらも行わない。
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/src/bootstrap.php';

use DropTime\Db\Database;
use DropTime\Evidence\HeadlessBrowser;
use DropTime\Fetch\BrowserClient;
use DropTime\Fetch\FetchJob;
use DropTime\Fetch\HostMeetPages;
use DropTime\Fetch\LatestRecordsFetcher;
use DropTime\Fetch\PortalClient;
use DropTime\Support\Config;

$onlyFolder = null;
$evidence = true;
$hostLiveOnly = false;
$args = array_slice($argv, 1);

for ($i = 0; $i < count($args); $i++) {
    match ($args[$i]) {
        '--folder' => $onlyFolder = rawurlencode(rawurldecode((string) ($args[++$i] ?? ''))),
        '--no-evidence' => $evidence = false,
        '--host-live' => $hostLiveOnly = true,
        default => null,
    };
}

Config::load(APP_ROOT . '/config/config.php');
$config = Config::instance();
date_default_timezone_set($config->string('app.timezone', 'America/Toronto'));

$job = FetchJob::fromConfig();

// 主催クラブの速報だけを読むときは、今日泳ぐ大会の置き場に絞る。無ければ何もしない（ログも書かない）。
$portalHost = (string) parse_url($config->string('fetch.portal_url', 'https://results.swimmeets.ca/'), PHP_URL_HOST);
$hostLiveToday = [];

if ($hostLiveOnly) {
    foreach (HostMeetPages::liveFolders(dirname($job->statePath()) . '/host-pages.json', date('Y-m-d'), [$portalHost]) as $place) {
        $swimsToday = $place['meet_id'] !== null && (int) Database::instance()->selectValue(
            'SELECT COUNT(*) FROM meet_sessions WHERE meet_id = :meet AND session_date = :today',
            ['meet' => $place['meet_id'], 'today' => date('Y-m-d')]
        ) > 0;

        if ($swimsToday) {
            $hostLiveToday[] = $place;
        }
    }

    if ($hostLiveToday === []) {
        exit(0);
    }
}

if (!$job->acquire()) {
    fwrite(STDERR, "別の取得が実行中です。終わってからもう一度実行してください。\n");
    exit(2);
}

$log = static function (string $line): void {
    echo date('H:i:s') . '  ' . $line . "\n";
};

$startedAt = date('c');
$job->writeStatus(['state' => 'running', 'started_at' => $startedAt]);
$log(($hostLiveOnly ? '主催クラブの速報だけを確認します（' : '最新の記録の取得を始めます（') . date('Y-m-d H:i T') . '）');

// 新しく投入した大会の、公開状態の証拠を撮る。capture-source.php に任せる。
$chrome = HeadlessBrowser::defaultPath();
$canCapture = $evidence && $config->bool('fetch.evidence', true) && is_executable($chrome);

if ($evidence && !$canCapture) {
    $log('ヘッドレス Chrome が無いため、出典の証拠は撮りません（開発環境で bin/capture-source.php を実行してください）。');
}

$favorites = Database::instance()->select(
    'SELECT DISTINCT s.last_name, s.first_name FROM favorites f JOIN swimmers s ON s.id = f.swimmer_id'
);

$afterCommit = static function (int $meetId, string $url, string $originals) use ($canCapture, $favorites, $log): void {
    if (!$canCapture) {
        return;
    }

    $run = static function (array $arguments) use ($log): void {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(APP_ROOT . '/bin/capture-source.php');

        foreach ($arguments as $argument) {
            $command .= ' ' . escapeshellarg((string) $argument);
        }

        exec($command . ' 2>&1', $output, $code);

        foreach ($output as $line) {
            $log('    ' . $line);
        }

        if ($code !== 0) {
            $log('    （証拠の保存に失敗。後で bin/capture-source.php で撮り直せます）');
        }
    };

    $log('  出典の証拠を保存しています');
    $run([$url, '--meet', $meetId, '--note', 'Meet results index (fetched automatically)']);
    $run(['--originals', $originals, '--source', $url, '--meet', $meetId]);

    foreach ($favorites as $swimmer) {
        $run(['--swimmer-pages', $swimmer['last_name'] . ', ' . $swimmer['first_name'], '--meet', $meetId]);
    }
};

$clubCode = $config->string('fetch.club_code');

$fetcher = new LatestRecordsFetcher(
    Database::instance(),
    new PortalClient(
        $config->string('fetch.portal_url', 'https://results.swimmeets.ca/'),
        $config->int('fetch.delay_ms', 300)
    ),
    $job->statePath(),
    APP_ROOT . '/var/manual/sources',
    $clubCode,
    $log,
    $afterCommit(...),
);

try {
    if ($clubCode === '') {
        throw new RuntimeException('config/config.php の fetch.club_code が空です（クラブ名は git に入れず、ここにだけ書く）');
    }
    $summary = $hostLiveOnly
        ? ['checked' => 0, 'unchanged' => 0, 'imported' => [], 'skipped' => [], 'failed' => [], 'requests' => 0]
        : $fetcher->run($onlyFolder);

    // 速報サイトに載らない大会: 主催クラブの大会ページの組分け表（fetch.host_pages）。
    $hostPages = array_values(array_filter((array) $config->get('fetch.host_pages', []), 'is_string'));

    if ($onlyFolder === null && !$hostLiveOnly && $hostPages !== []) {
        $log('主催クラブの大会ページを確認します');
        $host = (new HostMeetPages(
            Database::instance(),
            new PortalClient($hostPages[0], $config->int('fetch.delay_ms', 300)),
            $hostPages,
            dirname($job->statePath()) . '/host-pages.json',
            APP_ROOT . '/var/manual/sources',
            $clubCode,
            $log,
            $afterCommit(...),
            null,
            $config->string('tools.pdftotext', '/usr/bin/pdftotext'),
        ))->run();

        $summary['checked'] += $host['checked'];
        $summary['unchanged'] += $host['unchanged'];
        $summary['imported'] = [...$summary['imported'], ...$host['imported']];
        $summary['skipped'] = [...$summary['skipped'], ...$host['skipped']];
        $summary['failed'] = [...$summary['failed'], ...$host['failed']];
    }

    // 主催クラブが別の置き場に出す大会中の速報。ブラウザでしか開けない置き場があるため、
    // ヘッドレス Chrome がある環境だけで読む（2026-12-11 Yoshi の許可）。
    // Psych Sheet は入れない（組分け表の組・レーン・開始予定時刻のほうが新しく詳しいため）。
    $live = match (true) {
        $hostLiveOnly => $hostLiveToday,
        $onlyFolder === null => HostMeetPages::liveFolders(dirname($job->statePath()) . '/host-pages.json', date('Y-m-d'), [$portalHost]),
        default => [],
    };

    if ($live !== [] && !is_executable($chrome)) {
        $log(sprintf('主催クラブの速報 %d 件は、ヘッドレス Chrome が無いため読みません。', count($live)));
    } elseif ($live !== []) {
        $browser = new HeadlessBrowser($chrome);

        try {
            foreach ($live as $place) {
                $log('主催クラブの速報を確認します: ' . $place['base'] . $place['folder'] . '/');
                $result = (new LatestRecordsFetcher(
                    Database::instance(),
                    new BrowserClient($browser, $place['base'], $config->int('fetch.browser_delay_ms', 1000)),
                    dirname($job->statePath()) . '/browser-portals.json',
                    APP_ROOT . '/var/manual/sources',
                    $clubCode,
                    $log,
                    $afterCommit(...),
                    false,
                ))->runFolder($place['folder']);

                $summary['checked'] += $result['checked'];
                $summary['unchanged'] += $result['unchanged'];
                $summary['imported'] = [...$summary['imported'], ...$result['imported']];
                $summary['skipped'] = [...$summary['skipped'], ...$result['skipped']];
                $summary['failed'] = [...$summary['failed'], ...$result['failed']];
                $summary['requests'] += $result['requests'];
            }
        } finally {
            $browser->close();
        }
    }
} catch (Throwable $e) {
    $log('失敗: ' . $e->getMessage());
    $job->writeStatus(['state' => 'failed', 'started_at' => $startedAt, 'finished_at' => date('c'), 'error' => $e->getMessage()]);
    exit(1);
}

$pendingMerges = (int) Database::instance()->selectValue(
    'SELECT COUNT(*) FROM swimmer_merge_candidates WHERE status = :status',
    ['status' => 'pending']
);

$log(sprintf(
    '完了: 確認 %d 大会（うち変化なし %d）/ 投入 %d 大会 / 対象外 %d / 失敗 %d（通信 %d 回）',
    $summary['checked'],
    $summary['unchanged'],
    count($summary['imported']),
    count($summary['skipped']),
    count($summary['failed']),
    $summary['requests']
));

$job->writeStatus([
    'state' => 'done',
    'started_at' => $startedAt,
    'finished_at' => date('c'),
    'summary' => $summary,
    'pending_merges' => $pendingMerges,
]);

exit($summary['failed'] === [] ? 0 : 1);
