<?php

declare(strict_types=1);

/**
 * 利用者のデータ（src/Db/DataTables.php の USER_DATA）の行数を数える。反映の前後の比較に使う。
 *
 *   php bin/user-data-count.php                     # 数を 1 行の JSON で出す
 *   php bin/user-data-count.php --compare '<JSON>'   # 前の数と比べ、減っていれば終了コード 1
 *
 * 数だけを出す。中身（誰が何を登録したか）は出さない。
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/src/bootstrap.php';

use DropTime\Db\Database;
use DropTime\Db\DataTables;
use DropTime\Support\Config;

Config::load(APP_ROOT . '/config/config.php');
$now = DataTables::countUserData(Database::instance());

if (($argv[1] ?? '') !== '--compare') {
    echo json_encode($now), "\n";
    exit(0);
}

$before = json_decode((string) ($argv[2] ?? ''), true);

if (!is_array($before)) {
    fwrite(STDERR, "比べる前の数が読めません。\n");
    exit(2);
}

$ok = true;

foreach ($now as $table => $count) {
    $was = (int) ($before[$table] ?? 0);
    $guarded = in_array($table, DataTables::MUST_NOT_SHRINK, true);
    $mark = $guarded && $count < $was ? 'NG' : 'OK';
    $ok = $ok && $mark === 'OK';
    printf("  %s   %-20s %6d → %6d%s\n", $mark, $table, $was, $count, $guarded ? '' : '（期限切れで自然に減る）');
}

if (!$ok) {
    fwrite(STDERR, "利用者のデータが減りました。反映の前のバックアップ（var/backups）から戻せます。\n");
    exit(1);
}
