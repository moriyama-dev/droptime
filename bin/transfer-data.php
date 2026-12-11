<?php

declare(strict_types=1);

/**
 * 大会データ（大会・種目・結果・選手・チーム・統合の判定）を別の環境へ運ぶ。
 * 開発環境で取り込み・確認・統合の判定まで済ませた内容を、本番で同じ作業を
 * やり直さずに載せるためのもの。
 *
 *   php bin/transfer-data.php export <出力.json.gz>
 *   php bin/transfer-data.php import <入力.json.gz>            # 本番が空のときだけ
 *   php bin/transfer-data.php import <入力.json.gz> --replace  # 大会データを入れ替える
 *
 * 運ぶのは公開情報から作った表だけ。ログイン・セッション・お気に入り・
 * 取り込み履歴（端末や保護者に紐づくもの）は運ばない。
 * --replace でも、本番のお気に入りは選手 ID が同じなら残る（ID ごと運ぶため）。
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/src/bootstrap.php';

use DropTime\Db\Database;
use DropTime\Db\DataTables;
use DropTime\Matching\FavoriteRehome;
use DropTime\Support\Config;

Config::load(APP_ROOT . '/config/config.php');

/** 外部キーの親 → 子の順。利用者のデータ（お気に入りなど）は含めない（src/Db/DataTables.php）。 */
const TABLES = DataTables::MEET_DATA;

$command = $argv[1] ?? '';
$path = $argv[2] ?? '';
$replace = in_array('--replace', $argv, true);

if (!in_array($command, ['export', 'import'], true) || $path === '') {
    fwrite(STDERR, "使い方: php bin/transfer-data.php export|import <ファイル.json.gz> [--replace]\n");
    exit(2);
}

$db = Database::instance();
$pdo = $db->pdo();

if ($command === 'export') {
    $data = ['format' => 'droptime-transfer/1', 'exported_at' => gmdate('c'), 'tables' => [], 'upsert' => []];

    foreach (TABLES as $table) {
        $data['tables'][$table] = $pdo->query("SELECT * FROM `{$table}` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        printf("%-26s %6d 行\n", $table, count($data['tables'][$table]));
    }

    // 主催クラブの速報から測った所要時間。速報サイトの大会の分は本番が自分で測っているので運ばない。
    $portal = Config::instance()->string('fetch.portal_url', 'https://results.swimmeets.ca/');

    foreach (DataTables::WORKER_ADDITIVE as $table) {
        $statement = $pdo->prepare(
            "SELECT t.* FROM `{$table}` t JOIN meets m ON m.id = t.meet_id"
            . ' WHERE COALESCE(m.source_file, \'\') NOT LIKE ? ORDER BY t.meet_id, t.event_number, t.round'
        );
        $statement->execute([$portal . '%']);
        $data['upsert'][$table] = $statement->fetchAll(PDO::FETCH_ASSOC);
        printf("%-26s %6d 行（本番へ足す）\n", $table, count($data['upsert'][$table]));
    }

    file_put_contents($path, gzencode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 9));
    echo "書き出しました: {$path}\n";
    exit(0);
}

$data = json_decode((string) gzdecode((string) file_get_contents($path)), true, 512, JSON_THROW_ON_ERROR);

if (($data['format'] ?? '') !== 'droptime-transfer/1') {
    fwrite(STDERR, "形式が違います。\n");
    exit(1);
}

$existing = (int) $db->selectValue('SELECT COUNT(*) FROM meets');

if ($existing > 0 && !$replace) {
    fwrite(STDERR, "本番にすでに大会が {$existing} 件あります。入れ替えるときは --replace を付けてください（先に bin/backup.php を）。\n");
    exit(1);
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

try {
    $pdo->beginTransaction();

    // 入れ替え前のお気に入りと、指している選手の名前の鍵。選手 ID が変わっても付け替えられるように。
    $savedFavorites = array_map(static fn (array $r): array => [
        'id' => (int) $r['id'],
        'swimmer_id' => (int) $r['swimmer_id'],
        'normalized_key' => (string) ($r['normalized_key'] ?? ''),
        'birth_year' => $r['birth_year'] === null ? null : (int) $r['birth_year'],
    ], $db->select('SELECT f.id, f.swimmer_id, s.normalized_key, s.birth_year FROM favorites f LEFT JOIN swimmers s ON s.id = f.swimmer_id'));

    if ($replace) {
        // お気に入りなど利用者のデータは消さない（選手 ID ごと運ぶので、同じ選手を指したまま残る）。
        foreach (array_reverse(TABLES) as $table) {
            $pdo->exec("DELETE FROM `{$table}`");
        }
    }

    foreach (TABLES as $table) {
        $rows = $data['tables'][$table] ?? [];

        foreach (array_chunk($rows, 300) as $chunk) {
            $columns = array_keys($chunk[0]);
            $columnList = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns));
            $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
            $statement = $pdo->prepare("INSERT INTO `{$table}` ({$columnList}) VALUES " . implode(', ', array_fill(0, count($chunk), $placeholders)));
            $values = [];

            foreach ($chunk as $row) {
                foreach ($columns as $column) {
                    $values[] = $row[$column];
                }
            }

            $statement->execute($values);
        }

        printf("%-26s %6d 行\n", $table, count($rows));
    }

    // 常時起動 VM で測った所要時間を足す。本番の行は消さず、同じ種目の行だけ新しい値にする。
    foreach (DataTables::WORKER_ADDITIVE as $table) {
        $rows = $data['upsert'][$table] ?? [];

        foreach ($rows as $row) {
            $columns = array_keys($row);
            $statement = $pdo->prepare(
                "INSERT INTO `{$table}` (" . implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns)) . ')'
                . ' VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')'
                . ' ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn (string $c): string => "`{$c}` = VALUES(`{$c}`)", $columns))
            );
            $statement->execute(array_values($row));
        }

        printf("%-26s %6d 行（足した）\n", $table, count($rows));
    }

    // 指す選手が無くなったお気に入りは、統合の記録や名前で付け替える（src/Matching/FavoriteRehome.php）。
    $existing = array_fill_keys(array_map('intval', $pdo->query('SELECT id FROM swimmers')->fetchAll(PDO::FETCH_COLUMN)), true);
    $merges = [];

    foreach ($db->select('SELECT removed_id, kept_id FROM swimmer_merges WHERE undone_at IS NULL ORDER BY merged_at') as $merge) {
        $merges[(int) $merge['removed_id']] = (int) $merge['kept_id'];
    }

    $byKey = [];

    foreach ($savedFavorites as $favorite) {
        if (!isset($existing[$favorite['swimmer_id']]) && $favorite['normalized_key'] !== '' && !isset($byKey[$favorite['normalized_key']])) {
            $byKey[$favorite['normalized_key']] = array_map(
                static fn (array $r): array => ['id' => (int) $r['id'], 'birth_year' => $r['birth_year'] === null ? null : (int) $r['birth_year']],
                $db->select('SELECT id, birth_year FROM swimmers WHERE normalized_key = :k', ['k' => $favorite['normalized_key']]),
            );
        }
    }

    $plan = FavoriteRehome::plan($savedFavorites, $existing, $merges, $byKey);
    $merged = 0;

    foreach ($plan['moves'] as $favoriteId => $swimmerId) {
        $profileId = $db->selectValue('SELECT profile_id FROM favorites WHERE id = :id', ['id' => $favoriteId]);
        $already = $db->selectValue(
            'SELECT 1 FROM favorites WHERE profile_id = :p AND swimmer_id = :s',
            ['p' => $profileId, 's' => $swimmerId],
        );

        if ($already) {
            // 同じ家族が、残ったほうの選手もすでに登録している。重複になるので 1 つにまとめる。
            $db->execute('DELETE FROM favorites WHERE id = :id', ['id' => $favoriteId]);
            $merged++;
        } else {
            $db->execute('UPDATE favorites SET swimmer_id = :s WHERE id = :id', ['s' => $swimmerId, 'id' => $favoriteId]);
        }
    }

    // それでも指す先が無いものだけを片付ける（記録はログに残す。本番は取り込みの前に DB をバックアップ済み）。
    $lost = $pdo->exec('DELETE f FROM favorites f LEFT JOIN swimmers s ON s.id = f.swimmer_id WHERE s.id IS NULL');
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    fwrite(STDERR, 'エラー（何も変更していません）: ' . $e->getMessage() . "\n");
    exit(1);
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
printf(
    "お気に入り: 付け替え %d 件（うち重複をまとめた %d 件）・見つからず消した %d 件%s\n",
    count($plan['moves']),
    $merged,
    (int) $lost,
    $plan['lost'] === [] ? '' : '（お気に入り ID: ' . implode(', ', $plan['lost']) . '）',
);
// 管理画面の「状況」に、最後に受け取った時刻を出すための印（src/Support/SyncStatus.php）。
\DropTime\Support\SyncStatus::markReceived(APP_ROOT . '/var');
echo "取り込みました。\n";
