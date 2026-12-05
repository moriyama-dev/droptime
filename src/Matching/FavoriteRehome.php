<?php

declare(strict_types=1);

namespace DropTime\Matching;

/**
 * 大会データを入れ替えたあと、指す選手が無くなったお気に入りの行き先を決める。
 *
 * VM で選手を統合すると、消えたほうの選手 ID は本番からも無くなる。本番のお気に入りは
 * 本番で利用者が登録したものなので、黙って消さずに次の順で付け替える。
 *   1. 統合の記録（swimmer_merges）をたどり、残ったほうの選手へ
 *   2. それでも無ければ、同じ正規化した名前・同じ生年（不明はどちらでも可）の選手が
 *      1 人だけいれば、その選手へ
 * どちらでも決まらないものだけを「見つからない」とする。
 */
final class FavoriteRehome
{
    private const MAX_HOPS = 20;

    /**
     * @param list<array{id: int, swimmer_id: int, normalized_key: string, birth_year: ?int}> $favorites 入れ替え前のお気に入り
     * @param array<int, true> $existing 入れ替え後に存在する選手 ID
     * @param array<int, int> $merges 統合で消えた ID => 残った ID（取り消し済みは含めない）
     * @param array<string, list<array{id: int, birth_year: ?int}>> $byKey 正規化した名前 => 入れ替え後の選手
     * @return array{moves: array<int, int>, lost: list<int>} お気に入り ID => 新しい選手 ID、見つからないお気に入り ID
     */
    public static function plan(array $favorites, array $existing, array $merges, array $byKey): array
    {
        $moves = [];
        $lost = [];

        foreach ($favorites as $favorite) {
            $swimmerId = $favorite['swimmer_id'];

            if (isset($existing[$swimmerId])) {
                continue;
            }

            $target = self::followMerges($swimmerId, $existing, $merges)
                ?? self::matchByName($favorite['normalized_key'], $favorite['birth_year'], $byKey);

            if ($target === null) {
                $lost[] = $favorite['id'];
            } else {
                $moves[$favorite['id']] = $target;
            }
        }

        return ['moves' => $moves, 'lost' => $lost];
    }

    /**
     * @param array<int, true> $existing
     * @param array<int, int> $merges
     */
    private static function followMerges(int $swimmerId, array $existing, array $merges): ?int
    {
        $current = $swimmerId;

        for ($hop = 0; $hop < self::MAX_HOPS && isset($merges[$current]); $hop++) {
            $current = $merges[$current];

            if (isset($existing[$current])) {
                return $current;
            }
        }

        return null;
    }

    /** @param array<string, list<array{id: int, birth_year: ?int}>> $byKey */
    private static function matchByName(string $key, ?int $birthYear, array $byKey): ?int
    {
        $candidates = array_values(array_filter(
            $byKey[$key] ?? [],
            static fn (array $s): bool => $birthYear === null || $s['birth_year'] === null || $s['birth_year'] === $birthYear,
        ));

        return count($candidates) === 1 ? $candidates[0]['id'] : null;
    }
}
