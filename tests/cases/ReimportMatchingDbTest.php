<?php

declare(strict_types=1);

use DropTime\Chart\BarSvg;
use DropTime\Db\Database;
use DropTime\Matching\SwimmerMatcher;
use DropTime\Parser\ParsedSwimmer;
use DropTime\Support\Clock;
use DropTime\Support\Config;
use DropTime\Tests\Assert;

/**
 * 同じ大会を投入し直したとき、同姓同名の選手が新しい選手に分かれないこと。
 * 開発 DB に接続できる環境でだけ中身が走る（MergeServiceDbTest と同じ方式）。
 * テストデータは 'zzfetchtest' で始まる名前と大会名を使い、最後に必ず消す。
 */
$withDb = static function (callable $test): void {
    $configPath = APP_ROOT . '/config/config.php';

    if (!is_file($configPath)) {
        return;
    }

    try {
        Config::load($configPath);
        $db = Database::instance();
        $db->selectValue('SELECT 1');
    } catch (Throwable) {
        return;
    }

    $cleanup = static function () use ($db): void {
        $db->execute("DELETE FROM meets WHERE name = 'zzfetchtest meet'");
        $db->execute("DELETE FROM swimmers WHERE normalized_key LIKE 'zzfetchtest%'");
    };

    $cleanup();

    try {
        $test($db);
    } finally {
        $cleanup();
    }
};

return [
    '同じ大会の投入し直しでは、前回その大会で決まった選手を使う' => static function () use ($withDb): void {
        $withDb(static function (Database $db): void {
            $ann = new ParsedSwimmer('Zzfetchtest', 'Ann');
            $first = (new SwimmerMatcher($db))->resolve($ann, null);

            // 同姓同名の別の子が後から登録された状態。生年もチームも無いので区別できない。
            $now = Clock::utcNow();
            $db->insert(
                'INSERT INTO swimmers (full_name, last_name, first_name, normalized_key, created_at, updated_at)'
                . " VALUES ('Ann Zzfetchtest', 'Zzfetchtest', 'Ann', :key, :t, :t2)",
                ['key' => $ann->normalizedKey(), 't' => $now, 't2' => $now]
            );

            $meetId = $db->insert(
                "INSERT INTO meets (name, start_date, course, created_at, updated_at) VALUES ('zzfetchtest meet', '2026-01-01', 'SCM', :t, :t2)",
                ['t' => $now, 't2' => $now]
            );
            $eventId = $db->insert(
                "INSERT INTO events (meet_id, event_number, round, gender, distance, stroke, course)"
                . " VALUES (:m, '1', 'timed', 'F', 50, 'FR', 'SCM')",
                ['m' => $meetId]
            );
            $db->insert(
                "INSERT INTO results (event_id, swimmer_id, final_time_cs, status) VALUES (:e, :s, 3500, 'OK')",
                ['e' => $eventId, 's' => $first]
            );

            // 前回の判定を知らない照合は、区別できずに新しい選手を作ってしまう。
            $fresh = (new SwimmerMatcher($db))->resolve($ann, null);
            Assert::true($fresh !== $first, '前提: 同姓同名が 2 人いると新しい選手になる');
            $db->execute('DELETE FROM swimmers WHERE id = :id', ['id' => $fresh]);

            $matcher = new SwimmerMatcher($db);
            $matcher->rememberMeet($meetId);

            Assert::same($first, $matcher->resolve($ann, null), '同じ大会・同じ名前・同じチームは前回と同じ子');
        });
    },
    '棒の長さは 0〜1 に収め、縮めた区間は前回の長さまで描く' => static function (): void {
        $svg = BarSvg::render(0.9, 'now', 1.0);

        Assert::true(str_contains($svg, 'class="bar__fill" x="0" y="0" width="270.0"'));
        Assert::true(str_contains($svg, 'class="bar__gain" x="270.0" y="0" width="30.0"'));
        Assert::false(str_contains(BarSvg::render(1.5, 'now', 0.5), 'bar__gain'), '前回のほうが短ければ区間は無い');
        Assert::true(str_contains(BarSvg::render(-1.0), 'width="2.0"'), '0 でも細く見せる');
    },
    '名が先の名前は、姓と名の境目を変えて既存の選手に当てる' => static function () use ($withDb): void {
        $withDb(static function (Database $db): void {
            // 既存: 姓 "Van Zzfetchtest"・名 "Ann"（ほかの大会の「姓, 名」の書き方から登録された子）
            $existing = new ParsedSwimmer('Van Zzfetchtest', 'Ann');

            try {
                $id = (new SwimmerMatcher($db))->resolve($existing, null);

                // 速報の "Ann Van Zzfetchtest"。最後の語だけを姓とすると別人になってしまう。
                $live = new ParsedSwimmer('Zzfetchtest', 'Ann Van', null, 12, 'F', null, null, true);
                Assert::same($id, (new SwimmerMatcher($db))->resolve($live, null), '境目を変えた読み方で既存の子に当たる');

                // どの読み方も当たらなければ、最後の語を姓として新しく登録する。
                $other = new ParsedSwimmer('Zzfetchtest', 'Bea Lu', null, 12, 'F', null, null, true);
                $newId = (new SwimmerMatcher($db))->resolve($other, null);
                Assert::true($newId !== $id);
                Assert::same('Zzfetchtest', (string) $db->selectValue('SELECT last_name FROM swimmers WHERE id = :id', ['id' => $newId]));
            } finally {
                $db->execute("DELETE FROM swimmers WHERE normalized_key = :key", ['key' => $existing->normalizedKey()]);
            }
        });
    },
    '名が先の名前の読み方の候補' => static function (): void {
        $splits = (new ParsedSwimmer('C', 'A B', null, null, null, null, null, true))->nameSplits();
        Assert::same(2, count($splits));
        Assert::same(['C', 'A B'], [$splits[0]->lastName, $splits[0]->firstName]);
        Assert::same(['B C', 'A'], [$splits[1]->lastName, $splits[1]->firstName]);
        Assert::same(1, count((new ParsedSwimmer('C', 'A B'))->nameSplits()), '「姓, 名」の名前は読み方を変えない');
    },
];
