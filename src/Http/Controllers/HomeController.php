<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Domain\LatestComparison;
use DropTime\Domain\LiveSchedule;
use DropTime\Domain\Progression;
use DropTime\Http\Controller;
use DropTime\Http\ProfileSession;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Http\TestClock;
use DropTime\Push\WebPush;
use DropTime\Repository\FavoriteRepository;
use DropTime\Repository\RacePlanRepository;
use DropTime\Repository\SwimmerRepository;
use DropTime\Support\Clock;

/**
 * 保護者向けのトップ（下部タブの「スケジュール」）。お気に入りの選手の今日と、この先の予定だけを出す。
 * 過去の記録は「成績」「履歴」のタブで見る（2026-11-15 Yoshi の指示）。
 * プールサイドで「うちの子、次いつ？」「何時から何時まで会場にいればいい？」に 3 秒で答えるための画面。
 */
final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        $favorites = new FavoriteRepository($this->context->db);
        $profileId = ProfileSession::currentId();

        $favoriteSwimmers = $profileId !== null ? $favorites->favoritesOf($profileId) : [];

        // まだ 1 人も登録していない人（はじめて使う人）は、まず選手を登録する画面へ案内する。
        // そこに「まず応援する選手を登録しよう」の説明と検索の欄がある（templates/parent/favorites.php）。
        if ($favoriteSwimmers === []) {
            return $this->redirectToRoute('favorites');
        }

        $today = Clock::localToday();
        $now = Clock::now()->setTimezone(Clock::localZone())->format('Y-m-d H:i:s');
        // 管理者のテスト時刻（/admin/tools）。この端末のこの画面の表示だけを、その時刻として計算する。
        $testNow = TestClock::now();

        if ($testNow !== null) {
            $now = $testNow;
            $today = substr($testNow, 0, 10);
        }
        $planner = new RacePlanRepository($this->context->db, $this->context->config->int('schedule.lanes', 8));
        $planned = $planner->plan($favorites->upcomingEntries($profileId, $today), $today, $now);
        $todayWindows = RacePlanRepository::todayWindows($planned);
        $meetGroups = $this->withResults($this->withoutFinished($planned), $favorites);
        $meetDay = $todayWindows !== [] || array_filter($meetGroups, static fn (array $group): bool => $group['is_today']) !== [];

        return $this->view('parent/home', [
            'favoriteSwimmers' => $favoriteSwimmers,
            'meetGroups' => $meetGroups,
            'todayWindows' => $todayWindows,
            'vapidPublic' => $this->vapidPublic(),
            'testNow' => $testNow,
            // 大会の当日は、開いている間 1 分おきに表示を新しくする（カウントダウンと速報の補正）。
            'refreshSeconds' => $meetDay ? 60 : 0,
        ]);
    }

    /**
     * 泳ぎ終わった種目は「最近の結果」に出るので、前の日のものは「次に泳ぐレース」に並べない。
     * 今日泳ぎ終わった種目は、その日のうちは「泳ぎ終わりました」として時刻の順のまま残す
     * （2026-12-05 Yoshi の指示。終わった途端にカードが消えると、泳いだのかどうか分からなくなるため）。
     *
     * @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private function withoutFinished(array $groups): array
    {
        $kept = [];

        foreach ($groups as $group) {
            $group['entries'] = array_values(array_filter(
                $group['entries'],
                static fn (array $entry): bool => ($entry['live']['status'] ?? null) !== LiveSchedule::DONE
                    || (bool) ($entry['live']['is_today'] ?? false)
            ));

            if ($group['entries'] !== []) {
                $kept[] = $group;
            }
        }

        return $kept;
    }

    /**
     * 今日泳ぎ終わった種目に、取り込めた結果（タイム・順位）を付ける。まだ無ければ付けない。
     *
     * @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private function withResults(array $groups, FavoriteRepository $favorites): array
    {
        $pairs = [];

        foreach ($groups as $group) {
            foreach ($group['entries'] as $entry) {
                if (($entry['live']['status'] ?? null) === LiveSchedule::DONE) {
                    $pairs[] = ['swimmer_id' => (int) $entry['swimmer_id'], 'event_id' => (int) $entry['event_id']];
                }
            }
        }

        $results = $favorites->resultsFor($pairs);
        $comparisons = $this->comparisons($groups, $results);

        foreach ($groups as $g => $group) {
            foreach ($group['entries'] as $i => $entry) {
                $key = (int) $entry['swimmer_id'] . '|' . (int) $entry['event_id'];
                $groups[$g]['entries'][$i]['result'] = $results[$key] ?? null;
                $groups[$g]['entries'][$i]['compare'] = $comparisons[$key] ?? null;
            }
        }

        return $groups;
    }

    /**
     * 結果が届いた泳ぎの、前回の同じ種目との比較（成績タブの ① と同じ LatestComparison の 1 件）。
     * 選手ごとにその人の記録を 1 回だけ引き、大会ごとに比べる。
     *
     * @param list<array<string, mixed>> $groups
     * @param array<string, array<string, mixed>> $results 'swimmer_id|event_id' => 結果
     * @return array<string, array<string, mixed>> 'swimmer_id|event_id' => 比較
     */
    private function comparisons(array $groups, array $results): array
    {
        $wanted = [];

        foreach ($groups as $group) {
            foreach ($group['entries'] as $entry) {
                if (isset($results[(int) $entry['swimmer_id'] . '|' . (int) $entry['event_id']])) {
                    $wanted[(int) $entry['swimmer_id']][(int) $group['meet']['id']] = true;
                }
            }
        }

        $swimmers = new SwimmerRepository($this->context->db);
        $found = [];

        foreach ($wanted as $swimmerId => $meetIds) {
            $shapes = Progression::build(array_merge($swimmers->resultsOf($swimmerId), $swimmers->liveResultsOf($swimmerId)));

            foreach (array_keys($meetIds) as $meetId) {
                foreach (LatestComparison::of($shapes, $meetId)['races'] ?? [] as $race) {
                    $found[$swimmerId . '|' . (int) $race['swim']['event_id']] = $race;
                }
            }
        }

        return $found;
    }

    /** 通知の購読に使う公開鍵。設定が無ければ空（通知の欄を出さない）。 */
    private function vapidPublic(): string
    {
        $pem = $this->context->config->string('push.vapid_private', '');

        if ($pem === '') {
            return '';
        }

        try {
            return (new WebPush($pem, ''))->publicKey();
        } catch (\Throwable) {
            return '';
        }
    }
}
