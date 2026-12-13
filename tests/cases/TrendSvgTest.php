<?php

declare(strict_types=1);

use DropTime\Chart\TrendSvg;
use DropTime\Tests\Assert;

return [
    '1 回だけでは描かない' => static function (): void {
        Assert::same('', TrendSvg::render([['time_cs' => 5000, 'held_on' => '2026-11-13']]));
    },
    '前回 → 今回の区間を、速くなれば faster として描く' => static function (): void {
        $svg = TrendSvg::render([
            ['time_cs' => 5200, 'held_on' => '2026-10-02'],
            ['time_cs' => 5040, 'held_on' => '2026-11-13'],
            ['time_cs' => 5078, 'held_on' => '2026-12-11'],
            ['time_cs' => 4990, 'held_on' => '2026-12-12'],
        ], 'これまで');

        Assert::true(str_contains($svg, 'trend--faster'));
        Assert::true(str_contains($svg, 'trend__line'), '前回までの線');
        Assert::same(1, preg_match('/class="trend__step"[^>]*y1="([\d.]+)"[^>]*y2="([\d.]+)"/', $svg, $m));
        Assert::true((float) $m[2] > (float) $m[1], '下ほど速い');
        Assert::true(str_contains($svg, '>12/12</text>'), '泳いだ日を月/日で');
        Assert::true(str_contains($svg, '>49.90</text>'), '今回のタイム');
        Assert::true(str_contains($svg, 'aria-label="これまで"'));
    },
    '2 回だけなら区間だけ（前回までの線は無い）・遅くなれば slower' => static function (): void {
        $svg = TrendSvg::render([
            ['time_cs' => 5040, 'held_on' => '2026-11-13'],
            ['time_cs' => 5078, 'held_on' => '2026-12-11'],
        ]);

        Assert::true(str_contains($svg, 'trend--slower'));
        Assert::false(str_contains($svg, 'trend__line'));
    },
];
