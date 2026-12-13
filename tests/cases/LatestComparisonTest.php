<?php

declare(strict_types=1);

use DropTime\Domain\LatestComparison;
use DropTime\Domain\Progression;
use DropTime\Tests\Assert;

/** @return array<string, mixed> */
function latestRow(string $date, int $timeCs, int $distance, int $meetId, string $course = 'SCM', ?string $heldOn = null, int $sortOrder = 0): array
{
    return [
        'start_date' => $date,
        'session_date' => $heldOn,
        'session_day' => $heldOn === null ? null : (int) ((strtotime($heldOn) - strtotime($date)) / 86400) + 1,
        'sort_order' => $sortOrder,
        'final_time_cs' => $timeCs,
        'status' => 'OK',
        'is_relay' => 0,
        'distance' => $distance,
        'stroke' => 'FR',
        'course' => $course,
        'meet_id' => $meetId,
        'meet_name' => 'Test Meet ' . $meetId,
        'event_id' => $distance,
        'round' => 'timed',
        'age' => null,
    ];
}

return [
    '記録が無ければ null' => static function (): void {
        Assert::null(LatestComparison::of([]));
    },
    'いちばん新しい大会の泳ぎを、泳いだ日時の新しい順に並べる' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 3000, 50, 1),
            latestRow('2026-05-24', 2950, 50, 2, 'SCM', '2026-05-24', 10),
            latestRow('2026-02-08', 6500, 100, 1),
            latestRow('2026-05-24', 6200, 100, 2, 'SCM', '2026-05-25', 20),
            latestRow('2026-02-08', 3500, 25, 1),
            latestRow('2026-05-24', 3400, 25, 2, 'SCM', '2026-05-24', 30),
        ]));

        Assert::same(2, $latest['meet_id']);
        Assert::same('2026-05-24', $latest['date']);
        // event_id はこのテストでは距離と同じ。
        Assert::same([100, 25, 50], array_map(static fn (array $race): int => $race['swim']['event_id'], $latest['races']),
            '2 日目の泳ぎが先、同じ日はプログラムの後ろの方が先');
        Assert::same(
            [['date' => '2026-05-25', 'day' => 2, 'count' => 1], ['date' => '2026-05-24', 'day' => 1, 'count' => 2]],
            $latest['days']
        );
        Assert::false(isset($latest['races'][0]['now_bar']), 'タイムに比例した棒は作らない（画面は縮めた秒数を主役にする）');
    },
    '変化の棒は、この大会でいちばん大きく変わった割合を 1 にし、平方根で縮める' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 10000, 100, 1),
            latestRow('2026-05-24', 9800, 100, 2, 'SCM', '2026-05-24', 10),  // 2% 速い
            latestRow('2026-02-08', 5000, 50, 1),
            latestRow('2026-05-24', 5050, 50, 2, 'SCM', '2026-05-24', 20),   // 1% 遅い
        ]));

        $byDistance = [];

        foreach ($latest['races'] as $race) {
            $byDistance[$race['swim']['event_id']] = $race;
        }

        Assert::same(200, $byDistance[100]['gap_cs']);
        Assert::same(1.0, $byDistance[100]['gap_scale']);
        Assert::same(-50, $byDistance[50]['gap_cs']);
        Assert::same(round(sqrt(0.5), 6), round($byDistance[50]['gap_scale'], 6));
    },
    '小さな変化ばかりでも、棒の物差しは 1% を下回らない' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 10000, 100, 1),
            latestRow('2026-05-24', 9990, 100, 2),  // 0.1% 速い
        ]));

        Assert::same(round(sqrt(0.1), 6), round($latest['races'][0]['gap_scale'], 6));
    },
    'これまでの折れ線は、今回までのいちばん新しい回を古い順に' => static function (): void {
        $rows = [];

        foreach (range(1, 8) as $i) {
            $rows[] = latestRow(sprintf('2026-%02d-01', $i), 4000 - $i * 10, 50, $i);
        }

        $latest = LatestComparison::of(Progression::build($rows));
        $trend = $latest['races'][0]['trend'];

        Assert::same(6, count($trend));
        Assert::same([3970, 3960, 3950, 3940, 3930, 3920], array_map(static fn (array $swim): int => $swim['time_cs'], $trend));
    },
    'はじめての種目とコース違いには、変化の棒と折れ線を付けない' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 3000, 50, 1, 'SCM'),
            latestRow('2026-05-24', 2900, 50, 2, 'LCM'),
            latestRow('2026-05-24', 14000, 200, 2),
        ]));

        foreach ($latest['races'] as $race) {
            Assert::null($race['gap_cs']);
            Assert::null($race['gap_scale']);
            Assert::same([], $race['trend']);
        }
    },
    '速報で読んだ泳ぎを数え、大会の最終日を返す' => static function (): void {
        $live = latestRow('2026-05-24', 2950, 50, 2, 'SCM', '2026-05-26', 10) + ['is_live' => 1, 'end_date' => '2026-05-26'];
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 3000, 50, 1),
            $live,
        ]));

        Assert::same(1, $latest['live_count']);
        Assert::same('2026-05-26', $latest['end_date']);
        Assert::true($latest['races'][0]['swim']['is_live']);
    },
    'この大会のまとめ: 自己ベストの数と、縮めた合計' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 3000, 50, 1),
            latestRow('2026-05-24', 2950, 50, 2),   // 自己ベスト（−0.50）
            latestRow('2026-02-08', 6500, 100, 1),
            latestRow('2026-05-24', 6600, 100, 2),  // 遅くなった
            latestRow('2026-05-24', 14000, 200, 2), // はじめての種目
        ]));

        Assert::same(3, count($latest['races']));
        Assert::same(1, $latest['pb_count'], 'はじめての種目は「更新」に数えない');
        Assert::same(50, $latest['drop_cs'], '遅くなった分は引かない');
    },
    'コースが違う 1 つ前は参考で、まとめには数えない' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 3000, 50, 1, 'SCM'),
            latestRow('2026-05-24', 2900, 50, 2, 'LCM'),
        ]));

        Assert::true($latest['races'][0]['cross_course']);
        Assert::true($latest['races'][0]['highlight'], '50m プールで前回より速ければ光らせる');
        Assert::same(0, $latest['pb_count']);
        Assert::same(0, $latest['drop_cs']);
    },
];
