<?php

declare(strict_types=1);

use DropTime\Db\DataTables;
use DropTime\Matching\FavoriteRehome;
use DropTime\Tests\Assert;

/*
 * 利用者のデータ（ログイン・端末・お気に入り・通知の登録）を、今後の開発で消さないための見張り。
 */

/** マイグレーションの SQL から、コメントを除いた本文を返す。 */
$migrationSql = static function (): array {
    $files = [];

    foreach (glob(APP_ROOT . '/migrations/*.sql') ?: [] as $path) {
        $sql = (string) file_get_contents($path);
        $sql = (string) preg_replace('/--[^\n]*/', '', $sql);
        $sql = (string) preg_replace('#/\*.*?\*/#s', '', $sql);
        $files[basename($path)] = $sql;
    }

    return $files;
};

return [
    '同期で入れ替える表に、利用者のデータが入っていない' => static function (): void {
        Assert::same([], array_values(array_intersect(DataTables::MEET_DATA, DataTables::USER_DATA)));
    },
    '常時起動 VM から足す表は、入れ替える表とも利用者のデータとも別' => static function (): void {
        Assert::same([], array_values(array_intersect(DataTables::WORKER_ADDITIVE, DataTables::MEET_DATA)));
        Assert::same([], array_values(array_intersect(DataTables::WORKER_ADDITIVE, DataTables::USER_DATA)));
        // 足す表は消さない（入れ替えの DELETE は MEET_DATA だけ）。
        $script = (string) file_get_contents(APP_ROOT . '/bin/transfer-data.php');
        Assert::true(str_contains($script, 'ON DUPLICATE KEY UPDATE'));
    },
    '同期の取り込みは DataTables の大会データだけを使う' => static function (): void {
        $script = (string) file_get_contents(APP_ROOT . '/bin/transfer-data.php');
        Assert::true(str_contains($script, 'const TABLES = DataTables::MEET_DATA;'));

        foreach (DataTables::USER_DATA as $table) {
            if ($table === 'favorites') {
                continue; // 付け替えと、指す先が無いものの片付けだけは行う
            }

            Assert::false(str_contains($script, "`{$table}`") || str_contains($script, " {$table} "), $table . ' に触れている');
        }
    },
    'マイグレーションが利用者のデータの表を消さない' => static function () use ($migrationSql): void {
        foreach ($migrationSql() as $file => $sql) {
            foreach (DataTables::USER_DATA as $table) {
                $pattern = '/\b(DROP\s+TABLE(\s+IF\s+EXISTS)?|TRUNCATE(\s+TABLE)?|DELETE\s+FROM|RENAME\s+TABLE)\s+`?' . $table . '`?\b/i';
                Assert::false(preg_match($pattern, $sql) === 1, "{$file} が {$table} を消している");
            }
        }
    },
    '反映の前後で比べる表は、利用者のデータの中にある' => static function (): void {
        Assert::same([], array_values(array_diff(DataTables::MUST_NOT_SHRINK, DataTables::USER_DATA)));
    },
    'お気に入り: 選手が残っていれば何もしない' => static function (): void {
        $plan = FavoriteRehome::plan(
            [['id' => 1, 'swimmer_id' => 10, 'normalized_key' => 'doe jane', 'birth_year' => 2016]],
            [10 => true],
            [],
            [],
        );
        Assert::same(['moves' => [], 'lost' => []], $plan);
    },
    'お気に入り: 統合の記録をたどって残ったほうへ付け替える' => static function (): void {
        $plan = FavoriteRehome::plan(
            [['id' => 1, 'swimmer_id' => 10, 'normalized_key' => 'doe jane', 'birth_year' => 2016]],
            [30 => true],
            [10 => 20, 20 => 30],
            [],
        );
        Assert::same([1 => 30], $plan['moves']);
    },
    'お気に入り: 統合の記録が無ければ、同じ名前・同じ生年の 1 人へ付け替える' => static function (): void {
        $plan = FavoriteRehome::plan(
            [['id' => 1, 'swimmer_id' => 10, 'normalized_key' => 'doe jane', 'birth_year' => 2016]],
            [55 => true, 56 => true],
            [],
            ['doe jane' => [['id' => 55, 'birth_year' => 2016], ['id' => 56, 'birth_year' => 2012]]],
        );
        Assert::same([1 => 55], $plan['moves']);
    },
    'お気に入り: 同じ名前の候補が 2 人以上なら決めない' => static function (): void {
        $plan = FavoriteRehome::plan(
            [['id' => 1, 'swimmer_id' => 10, 'normalized_key' => 'doe jane', 'birth_year' => null]],
            [55 => true, 56 => true],
            [],
            ['doe jane' => [['id' => 55, 'birth_year' => 2016], ['id' => 56, 'birth_year' => 2012]]],
        );
        Assert::same(['moves' => [], 'lost' => [1]], $plan);
    },
    'お気に入り: 統合の記録が輪になっていても止まる' => static function (): void {
        $plan = FavoriteRehome::plan(
            [['id' => 1, 'swimmer_id' => 10, 'normalized_key' => '', 'birth_year' => null]],
            [],
            [10 => 20, 20 => 10],
            [],
        );
        Assert::same([1], $plan['lost']);
    },
];
