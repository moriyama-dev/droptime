<?php

declare(strict_types=1);

use DropTime\Chart\SparklineSvg;
use DropTime\Tests\Assert;

return [
    '2 点以上で、目盛りも文字も無い小さな折れ線を返す' => static function (): void {
        $svg = SparklineSvg::render([
            ['time_cs' => 4512, 'is_pb' => true],
            ['time_cs' => 4380, 'is_pb' => true],
        ]);

        Assert::true(str_starts_with($svg, '<svg class="spark"'), 'SVG で始まる');
        Assert::true(str_contains($svg, 'spark__line'), '折れ線がある');
        Assert::false(str_contains($svg, '<text'), '文字は入れない');
        Assert::true(str_contains($svg, 'aria-hidden="true"'), '飾りなので読み上げない');
    },
    '1 点では描かない' => static function (): void {
        Assert::same('', SparklineSvg::render([['time_cs' => 4512, 'is_pb' => true]]));
    },
    '上ほど速い（縮めたら線が上がる）' => static function (): void {
        $svg = SparklineSvg::render([
            ['time_cs' => 4512, 'is_pb' => true],
            ['time_cs' => 4380, 'is_pb' => true],
        ]);

        Assert::same(1, preg_match('/points="([\d.]+),([\d.]+) ([\d.]+),([\d.]+)"/', $svg, $m));
        Assert::true((float) $m[4] < (float) $m[2], '速い 2 回目のほうが上（y が小さい）');
        Assert::true((float) $m[3] > (float) $m[1], '左から右へ進む');
    },
    '最後が自己ベストなら金色の点だけ、違えば最後の回にも点を打つ' => static function (): void {
        $pbLast = SparklineSvg::render([['time_cs' => 4512], ['time_cs' => 4380]]);
        Assert::same(1, substr_count($pbLast, 'spark__pb'));
        Assert::same(0, substr_count($pbLast, 'spark__last'));

        $pbEarlier = SparklineSvg::render([['time_cs' => 4512], ['time_cs' => 4380], ['time_cs' => 4420]]);
        Assert::same(1, substr_count($pbEarlier, 'spark__pb'));
        Assert::same(1, substr_count($pbEarlier, 'spark__last'));
    },
    '全部同じタイムでも壊れない' => static function (): void {
        $svg = SparklineSvg::render([['time_cs' => 4000], ['time_cs' => 4000], ['time_cs' => 4000]]);

        Assert::true(str_contains($svg, 'spark__line'));
        Assert::false(str_contains($svg, 'NAN'), 'NaN が混ざらない');
        Assert::false(str_contains($svg, 'INF'), 'INF が混ざらない');
    },
];
