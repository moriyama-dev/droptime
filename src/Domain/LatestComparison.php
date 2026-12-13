<?php

declare(strict_types=1);

namespace DropTime\Domain;

/**
 * 「いちばん新しい大会の泳ぎ」と「その 1 つ前」の比較。成績タブの ① で使う。
 * Progression::build() の結果（種目の形ごとの泳ぎの系列）から組み立てる。
 */
final class LatestComparison
{
    /**
     * ① いちばん新しい大会の泳ぎと、それぞれの「1 つ前」の泳ぎ。
     *
     * 1 つ前は同じ種目（距離・泳法・コース）の直前の泳ぎ。同じ大会の予選と
     * 決勝なら、決勝の 1 つ前は予選になる。画面では縮めた秒数を主役にして出す
     *（templates/parent/_cmp-card.php）。
     *
     * 並びは泳いだ日時の新しい順（大会の何日目か → プログラムの順）。大会中は、
     * 泳ぎ終わった種目から順に上へ積み上がっていく。画面は日ごとに見出しを立てる。
     *
     * 各泳ぎには、前回との変化を絵で見せるための値も付ける。
     *   gap_cs / gap_pct … 前回より速くなった 1/100 秒と割合（遅くなれば負）。同じコースで比べられるときだけ。
     *   gap_scale        … 変化の棒の長さ（0〜1）。この大会でいちばん大きく変わった種目を 1 にした割合の平方根。
     *                      距離の違う種目を並べても比べられるよう、秒数ではなく割合で揃える。
     *   trend            … この種目のこれまで（いちばん新しい $trendLimit 回。古い順）。小さな折れ線にする。
     *
     * $meetId を渡すと、その大会の泳ぎだけを比べる（ホームの「この大会の泳ぎ」）。
     *
     * @param list<array<string, mixed>> $shapes
     * 戻り値の pb_count は、この大会で自己ベストを更新した泳ぎの数（初めての種目は数えない）。
     * drop_cs は、前回より速かった泳ぎで縮めた 1/100 秒の合計。
     *
     * @return array{meet_name: string, meet_id: int, date: string, end_date: string, races: list<array<string, mixed>>,
     *               days: list<array{date: string, day: ?int, count: int}>, live_count: int, pb_count: int, drop_cs: int}|null
     */
    public static function of(array $shapes, ?int $meetId = null, int $trendLimit = 6): ?array
    {
        $latestDate = '';

        foreach ($shapes as $shape) {
            foreach ($shape['swims'] as $swim) {
                if ($meetId === null || $swim['meet_id'] === $meetId) {
                    $latestDate = max($latestDate, $swim['date']);
                }
            }
        }

        if ($latestDate === '') {
            return null;
        }

        $races = [];
        $meet = null;

        foreach ($shapes as $shape) {
            foreach ($shape['swims'] as $index => $swim) {
                if ($swim['date'] !== $latestDate || ($meetId !== null && $swim['meet_id'] !== $meetId)) {
                    continue;
                }

                $meet ??= ['meet_name' => $swim['meet_name'], 'meet_id' => $swim['meet_id']];
                $previous = $index > 0 ? $shape['swims'][$index - 1] : null;
                $crossCourse = false;

                // 同じコースで初めてなら、別のコース（25m / 50m プール）の 1 つ前を参考に出す。
                // コースが違うタイムは同じ物差しでないので、参考として出す（cross_course）。
                if ($previous === null) {
                    $previous = self::previousInOtherCourse($shapes, $shape, $latestDate);
                    $crossCourse = $previous !== null;
                }

                $isLong = $shape['course'] === 'LCM';

                // 光らせるのは、本当に速くなったと言えるときだけ。同じコースの自己ベスト更新か、
                // 50m プール（ターンが少なく、ふつう 25m プールより遅くなる）で前回より速いとき。
                $highlight = $previous !== null && ($crossCourse
                    ? $isLong && $swim['time_cs'] < $previous['time_cs']
                    : $swim['is_pb']);

                $comparable = $previous !== null && !$crossCourse;
                $gapCs = $comparable ? (int) $previous['time_cs'] - (int) $swim['time_cs'] : null;

                $races[] = [
                    'label' => $shape['label'],
                    'swim' => $swim,
                    'previous' => $previous,
                    'cross_course' => $crossCourse,
                    'highlight' => $highlight,
                    'gap_cs' => $gapCs,
                    'gap_pct' => $gapCs === null ? null : $gapCs / max(1, (int) $previous['time_cs']) * 100,
                    'gap_scale' => null,
                    'trend' => $comparable
                        ? array_slice(array_slice($shape['swims'], 0, $index + 1), -max(2, $trendLimit))
                        : [],
                ];
            }
        }

        // 泳いだ日時の新しい順（日 → プログラムの順）。同じ日・同じ順番は種目名で揃える。
        usort($races, static fn (array $a, array $b): int =>
            [$b['swim']['held_on'], $b['swim']['sort_order'], $a['label']]
            <=> [$a['swim']['held_on'], $a['swim']['sort_order'], $b['label']]);

        // 変化の棒の物差し。この大会でいちばん大きく変わった割合を 1 にする。
        // ただし 1% より小さな変化ばかりの大会で、0.1 秒が棒いっぱいに見えないよう、物差しは 1% を下回らせない。
        $widest = 1.0;

        foreach ($races as $race) {
            if ($race['gap_pct'] !== null) {
                $widest = max($widest, abs($race['gap_pct']));
            }
        }

        foreach ($races as $i => $race) {
            if ($race['gap_pct'] !== null) {
                // 平方根で縮める。大きく遅くなった種目が物差しになっても、0.1 秒の自己ベストが
                // 点にしか見えない、ということが起きないように（長さの大小の順は変わらない）。
                $races[$i]['gap_scale'] = sqrt(min(1.0, abs($race['gap_pct']) / $widest));
            }
        }

        // 日ごとの見出し（新しい日が先）。
        $days = [];

        foreach ($races as $race) {
            $day = $race['swim']['held_on'];
            $days[$day] ??= ['date' => $day, 'day' => $race['swim']['session_day'], 'count' => 0];
            $days[$day]['count']++;
        }

        // ページのいちばん上に出す、この大会のまとめ。数えるのは同じコースで比べられる泳ぎだけ
        //（コース違いは同じ物差しでないので入れない）。
        $pbCount = 0;
        $dropCs = 0;

        foreach ($races as $race) {
            if ($race['previous'] === null || $race['cross_course']) {
                continue;
            }

            $pbCount += $race['swim']['is_pb'] ? 1 : 0;
            $dropCs += max(0, -(int) $race['swim']['delta_cs']);
        }

        return $meet + [
            'date' => $latestDate,
            'end_date' => max(array_map(static fn (array $race): string => $race['swim']['meet_end'], $races)),
            'races' => $races,
            'days' => array_values($days),
            'live_count' => count(array_filter($races, static fn (array $race): bool => $race['swim']['is_live'])),
            'pb_count' => $pbCount,
            'drop_cs' => $dropCs,
        ];
    }

    /**
     * 同じ距離・泳法を、別のコースで最後に泳いだ記録（$before の日付より前）。
     *
     * @param list<array<string, mixed>> $shapes
     * @param array<string, mixed>       $shape
     * @return array<string, mixed>|null 泳ぎの行に 'course' を足したもの
     */
    private static function previousInOtherCourse(array $shapes, array $shape, string $before): ?array
    {
        $found = null;

        foreach ($shapes as $other) {
            if ($other['distance'] !== $shape['distance'] || $other['stroke'] !== $shape['stroke'] || $other['course'] === $shape['course']) {
                continue;
            }

            foreach ($other['swims'] as $swim) {
                if ($swim['date'] < $before && ($found === null || $swim['date'] >= $found['date'])) {
                    $found = $swim + ['course' => $other['course']];
                }
            }
        }

        return $found;
    }
}
