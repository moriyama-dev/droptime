<?php

declare(strict_types=1);

namespace DropTime\Chart;

use DropTime\Domain\SwimTime;

/**
 * 1 つの種目の「これまで」を、前回 → 今回の 1 区間を目立たせて描く小さな折れ線（成績タブ ① のカード）。
 *
 * 縦は下ほど速い（タイムが縮めば線が下がる。LineChartSvg・SparklineSvg と同じ）。横は泳いだ順に等間隔。
 * 前回 → 今回の区間だけを太く描き、速くなれば金色、遅くなれば灰色の点線にする。
 * 今回の点の上（または下）にタイム、各点の下に泳いだ日（月/日）を添える。
 *
 * 文字を入れるので、横だけを伸ばす preserveAspectRatio="none" は使わない（縦横同じ比率で縮む）。
 * 線が伸びる動きと点が弾む動きは CSS に任せる（pathLength="100" は LineChartSvg と同じ理由）。
 */
final class TrendSvg
{
    private const WIDTH = 320;
    private const HEIGHT = 110;
    private const PAD_X = 26;
    private const PAD_TOP = 22;
    private const PAD_BOTTOM = 44;

    /**
     * @param list<array{time_cs: int, held_on?: string, date?: string, is_pb?: bool}> $swims 古い順（最後が今回）
     * @param string $label 読み上げ用の説明
     */
    public static function render(array $swims, string $label = ''): string
    {
        $count = count($swims);

        if ($count < 2) {
            return '';
        }

        $times = array_map(static fn (array $swim): int => (int) $swim['time_cs'], $swims);
        $fastest = min($times);
        $slowest = max($times);
        $plotW = self::WIDTH - self::PAD_X * 2;
        $plotH = self::HEIGHT - self::PAD_TOP - self::PAD_BOTTOM;

        $points = [];

        foreach ($times as $index => $time) {
            $x = self::PAD_X + $index / ($count - 1) * $plotW;
            $y = $slowest === $fastest
                ? self::PAD_TOP + $plotH / 2
                : self::PAD_TOP + ($slowest - $time) / ($slowest - $fastest) * $plotH;
            $points[] = [$x, $y];
        }

        $last = $count - 1;
        $now = $times[$last];
        $prev = $times[$last - 1];
        $variant = $now < $prev ? 'faster' : ($now > $prev ? 'slower' : 'same');

        $svg = sprintf(
            '<svg class="trend trend--%s" viewBox="0 0 %d %d" role="img" aria-label="%s" focusable="false">',
            $variant,
            self::WIDTH,
            self::HEIGHT,
            self::e($label)
        );

        // それまでの線（前回まで）。3 回以上泳いでいるときだけ。
        if ($count > 2) {
            $svg .= sprintf(
                '<polyline class="trend__line" pathLength="100" points="%s"/>',
                implode(' ', array_map(static fn (array $p): string => sprintf('%.1f,%.1f', $p[0], $p[1]), array_slice($points, 0, $last)))
            );
        }

        // 前回 → 今回の区間。
        $svg .= sprintf(
            '<line class="trend__step" pathLength="100" x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>',
            $points[$last - 1][0],
            $points[$last - 1][1],
            $points[$last][0],
            $points[$last][1]
        );

        foreach ($points as $index => [$x, $y]) {
            $class = match (true) {
                $index === $last => 'trend__dot trend__dot--now',
                $index === $last - 1 => 'trend__dot trend__dot--prev',
                default => 'trend__dot',
            };
            $svg .= sprintf('<circle class="%s" cx="%.1f" cy="%.1f" r="%.1f"/>', $class, $x, $y, $index === $last ? 5.5 : 3.5);

            $day = (string) ($swims[$index]['held_on'] ?? $swims[$index]['date'] ?? '');

            if (preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $day, $m) === 1) {
                $svg .= sprintf(
                    '<text class="trend__date%s" x="%.1f" y="%d" text-anchor="middle">%d/%d</text>',
                    $index === $last ? ' trend__date--now' : '',
                    $x,
                    self::HEIGHT - 6,
                    (int) $m[1],
                    (int) $m[2]
                );
            }
        }

        // 今回のタイム。点の左に置き、前回から入ってくる線と反対側（線が下から来れば上、上から来れば下）にずらす。
        [$nx, $ny] = $points[$last];
        $above = $points[$last - 1][1] >= $ny;
        $svg .= sprintf(
            '<text class="trend__time" x="%.1f" y="%.1f" text-anchor="end">%s</text>',
            $nx + 4,
            $above ? $ny - 10 : $ny + 20,
            self::e(SwimTime::format($now))
        );

        return $svg . '</svg>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
