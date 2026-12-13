<?php

declare(strict_types=1);

use DropTime\Chart\LineChartSvg;
use DropTime\Tests\Assert;

/** @return array<string, mixed> */
function chartShape(array $swims): array
{
    return ['label' => '50m 自由形（SCM）', 'swims' => $swims];
}

return [
    '2 点以上で SVG を返す' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
        ]));

        Assert::true(str_starts_with($svg, '<svg'), 'SVG で始まる');
        Assert::true(str_contains($svg, 'polyline'), '折れ線がある');
        Assert::same(2, substr_count($svg, 'chart__pb-ring'), 'PB マークが 2 つ');
        Assert::true(str_contains($svg, 'role="img"'));
    },
    '下ほど速い（縮めたら線が下がる・右肩下がり）' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
        ]));

        Assert::same(1, preg_match('/class="chart__line" points="[\d.]+,([\d.]+) [\d.]+,([\d.]+)"/', $svg, $m));
        Assert::true((float) $m[2] > (float) $m[1], '速い 2 回目のほうが下（y が大きい）');
    },
    '1 点では描かない' => static function (): void {
        Assert::same('', LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
        ])));
    },
    '同日の 2 点でも壊れない' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2026-02-08', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
        ]));

        Assert::true(str_contains($svg, 'polyline'));
        Assert::false(str_contains($svg, 'NAN'), 'NaN が混ざらない');
    },
    '同年齢の中央値がそろっていれば線をもう 1 本重ねる' => static function (): void {
        $peer = static fn (int $median): array => ['peer' => ['median_cs' => $median]];

        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true, 'rank' => $peer(4400)],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true, 'rank' => $peer(4350)],
        ]));

        Assert::true(str_contains($svg, 'chart__peer-line'));
        Assert::same(2, substr_count($svg, 'pathLength="100"'), '自分の線と同年齢の線の 2 本');
    },
    '中央値が 1 回でも欠けていれば重ねない' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true, 'rank' => ['peer' => ['median_cs' => 4400]]],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true, 'rank' => ['peer' => null]],
        ]));

        Assert::false(str_contains($svg, 'chart__peer-line'), '線が飛ぶくらいなら描かない');
    },
    '順位が付いていない系列でも従来どおり描ける' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
        ]));

        Assert::true(str_contains($svg, 'chart__line'));
        Assert::false(str_contains($svg, 'chart__peer-line'));
    },
    '同年齢の中央値もグラフの範囲に収まる' => static function (): void {
        // 中央値が自分より大きく外側にあるとき、はみ出さずに軸が広がること。
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true, 'rank' => ['peer' => ['median_cs' => 3000]]],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true, 'rank' => ['peer' => ['median_cs' => 3100]]],
        ]));

        preg_match_all('/class="chart__peer-line" points="([^"]+)"/', $svg, $m);
        Assert::same(1, count($m[1]));

        foreach (explode(' ', $m[1][0]) as $point) {
            $y = (float) explode(',', $point)[1];
            Assert::true($y >= 16.0 && $y <= 184.0, '描画領域の中に収まる: ' . $y);
        }
    },
    'ラベルの特殊文字がエスケープされる' => static function (): void {
        $svg = LineChartSvg::render([
            'label' => 'A<b>&"c"',
            'swims' => [
                ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
                ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
            ],
        ]);

        Assert::false(str_contains($svg, '<b>'));
        Assert::true(str_contains($svg, '&lt;b&gt;'));
    },
    '日付の目盛りは最初・最後・自己ベストの日の 3 つまで' => static function (): void {
        $swims = [];

        foreach (['2025-01-10', '2025-03-01', '2025-05-01', '2025-07-01', '2025-09-01', '2025-11-01', '2026-01-10', '2026-03-01'] as $i => $date) {
            // 5 回目（2025-09-01）がいちばん速い。
            $swims[] = ['date' => $date, 'time_cs' => $i === 4 ? 4000 : 4500 - $i * 10, 'is_pb' => $i <= 4];
        }

        $svg = LineChartSvg::render(chartShape($swims));
        preg_match_all('/<text class="chart__tick"[^>]*text-anchor="(start|middle|end)">([^<]+)</', $svg, $m);

        Assert::same(['start', 'middle', 'end'], $m[1], '両端は内側へ寄せ、自己ベストは真ん中合わせ');
        Assert::same(['25/1/10', '25/9/1', '26/3/1'], $m[2]);
    },
    '自己ベストが最初か最後の日なら、日付の目盛りは 2 つ' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2026-01-10', 'time_cs' => 4450, 'is_pb' => true],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
        ]));

        Assert::same(2, preg_match_all('/<text class="chart__tick"[^>]*text-anchor="(start|middle|end)">/', $svg));
    },
    '自己ベストの日が端に近いときは、重なるので出さない' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-01-01', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2025-01-20', 'time_cs' => 4300, 'is_pb' => true],
            ['date' => '2026-01-01', 'time_cs' => 4400, 'is_pb' => false],
        ]));

        Assert::same(0, preg_match_all('/text-anchor="middle">/', $svg), '最初の日付のすぐ隣なので省く');
    },
    '図は携帯の幅で作る（文字が縮まずに読める）' => static function (): void {
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true],
        ]));

        Assert::true(str_contains($svg, 'viewBox="0 0 360 214"'), '同年齢の線が無いときは凡例の段を取らない');
    },
    '同年齢の線があるときは、名前を図の下の凡例に出す' => static function (): void {
        $peer = static fn (int $median): array => ['peer' => ['median_cs' => $median]];
        $svg = LineChartSvg::render(chartShape([
            ['date' => '2025-10-19', 'time_cs' => 4512, 'is_pb' => true, 'rank' => $peer(4400)],
            ['date' => '2026-02-08', 'time_cs' => 4380, 'is_pb' => true, 'rank' => $peer(4350)],
        ]));

        Assert::true(str_contains($svg, 'viewBox="0 0 360 234"'), '凡例の段だけ背が高くなる');
        Assert::true(str_contains($svg, 'chart__legend-line'));
        Assert::same(1, preg_match('/class="chart__peer-label" x="\d+" y="(\d+)"/', $svg, $m));
        Assert::true((int) $m[1] > 214, '凡例は日付の目盛りより下');
    },
];
