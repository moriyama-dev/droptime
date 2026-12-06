<?php

declare(strict_types=1);

use DropTime\Domain\LatestComparison;
use DropTime\Domain\Progression;
use DropTime\Tests\Assert;

/** @return array<string, mixed> */
function latestRow(string $date, int $timeCs, int $distance, int $meetId, string $course = 'SCM'): array
{
    return [
        'start_date' => $date,
        'sort_order' => 0,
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
    'いちばん新しい大会の泳ぎを、縮めた幅の大きい順に並べる' => static function (): void {
        $latest = LatestComparison::of(Progression::build([
            latestRow('2026-02-08', 3000, 50, 1),
            latestRow('2026-05-24', 2950, 50, 2),
            latestRow('2026-02-08', 6500, 100, 1),
            latestRow('2026-05-24', 6200, 100, 2),
        ]));

        Assert::same(2, $latest['meet_id']);
        Assert::same('2026-05-24', $latest['date']);
        Assert::same([-300, -50], array_map(static fn (array $race): int => $race['swim']['delta_cs'], $latest['races']));
        Assert::false(isset($latest['races'][0]['now_bar']), '棒は作らない（画面は縮めた秒数を主役にする）');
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
