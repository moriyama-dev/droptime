<?php

declare(strict_types=1);

namespace DropTime\Chart;

/**
 * 種目の行に添える、小さな折れ線。目盛りも文字も無い「形だけ」のグラフ。
 *
 * 成績タブの ② は、種目を 1 行ずつに畳んで並べる。畳んだままでも
 * 「だんだん上がっている」が見えるよう、行の中にこの線を置く。
 * 開くと、目盛りつきの大きなグラフ（LineChartSvg）が出る。
 *
 * 縦は LineChartSvg と同じで、下ほど速い。横は泳いだ順に等間隔
 * （小さい図なので、日付の間隔より回数の流れを見せる）。
 * 自己ベストの回に金色の点、いちばん新しい回に輪の点を打つ。
 *
 * 線が伸びる動きは CSS に任せる（pathLength="100" は LineChartSvg と同じ理由）。
 */
final class SparklineSvg
{
    private const WIDTH = 120;
    private const HEIGHT = 32;
    private const PAD_X = 5;
    private const PAD_Y = 6;

    /**
     * @param list<array{time_cs: int, is_pb?: bool}> $swims 古い順
     */
    public static function render(array $swims): string
    {
        $count = count($swims);

        if ($count < 2) {
            return '';
        }

        $times = array_map(static fn (array $swim): int => (int) $swim['time_cs'], $swims);
        $fastest = min($times);
        $slowest = max($times);

        $plotW = self::WIDTH - self::PAD_X * 2;
        $plotH = self::HEIGHT - self::PAD_Y * 2;

        $points = [];

        foreach ($times as $index => $time) {
            $x = self::PAD_X + $index / ($count - 1) * $plotW;
            // 下ほど速い（縮めたら線が下がる）。全部同じタイムなら真ん中に 1 本。
            $y = $slowest === $fastest
                ? self::HEIGHT / 2
                : self::PAD_Y + ($slowest - $time) / ($slowest - $fastest) * $plotH;
            $points[] = [$x, $y];
        }

        $svg = sprintf(
            '<svg class="spark" viewBox="0 0 %d %d" width="%d" height="%d" aria-hidden="true" focusable="false">',
            self::WIDTH,
            self::HEIGHT,
            self::WIDTH,
            self::HEIGHT
        );

        $svg .= sprintf(
            '<polyline class="spark__line" pathLength="100" points="%s"/>',
            implode(' ', array_map(static fn (array $p): string => sprintf('%.1f,%.1f', $p[0], $p[1]), $points))
        );

        // 自己ベスト（いちばん速い回。同じタイムが複数あれば最初に出した回）。
        $bestIndex = (int) array_search($fastest, $times, true);
        $lastIndex = $count - 1;

        if ($bestIndex !== $lastIndex) {
            $svg .= sprintf(
                '<circle class="spark__last" cx="%.1f" cy="%.1f" r="2.6"/>',
                $points[$lastIndex][0],
                $points[$lastIndex][1]
            );
        }

        $svg .= sprintf(
            '<circle class="spark__pb" cx="%.1f" cy="%.1f" r="3.2"/>',
            $points[$bestIndex][0],
            $points[$bestIndex][1]
        );

        return $svg . '</svg>';
    }
}
