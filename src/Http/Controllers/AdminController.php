<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Fetch\FetchJob;
use DropTime\Http\Controller;
use DropTime\Http\Flash;
use DropTime\Http\Request;
use DropTime\Http\Response;

/**
 * 管理画面のトップと、取得の様子。
 * 到達には保護者の合言葉に加えて管理者の合言葉が必要（Access::ADMIN）。
 *
 * 大会データの正は常時起動 VM（取得・取り込み・選手の統合はそこで行い、bin/sync-prod.sh が本番へ運ぶ）。
 * 本番で大会データを変えても次の同期で戻るので、取り込み・取得の開始・統合の画面は 2026-12-11 に外した。
 * 取得の結果とログ（var/fetch/status.json・last.log）は常時起動 VM が同期のたびに本番へ写す。
 */
final class AdminController extends Controller
{
    public function index(Request $request): Response
    {
        $meets = $this->context->db->select(
            'SELECT m.id, m.name, m.start_date, m.course,'
            . ' (SELECT COUNT(*) FROM events e WHERE e.meet_id = m.id) AS event_count'
            . ' FROM meets m ORDER BY m.start_date DESC, m.id DESC LIMIT 20'
        );

        // 出典の証拠が 1 件も無い大会。新しい大会を取り込んだら撮り忘れないように出す。
        $evidence = \DropTime\Evidence\EvidenceStore::fromConfig();
        $covered = [];

        foreach ($evidence->all() as $capture) {
            foreach ((array) ($capture['meet_ids'] ?? []) as $meetId) {
                $covered[(int) $meetId] = true;
            }
        }

        $unproven = array_values(array_filter($meets, static fn (array $m): bool => !isset($covered[(int) $m['id']])));

        $fetch = FetchJob::fromConfig();

        return $this->view('admin/home', [
            'fetchRunning' => $fetch->isRunning(),
            'fetchStatus' => $fetch->status(),
            'unproven' => $unproven,
            'meets' => $meets,
            'unreadFeedback' => (new \DropTime\Feedback\FeedbackRepository($this->context->db))->unreadCount(),
            'sync' => \DropTime\Support\SyncStatus::read(APP_ROOT . '/var'),
            'flash' => Flash::pull(),
        ]);
    }

    public function fetchShow(Request $request): Response
    {
        $job = FetchJob::fromConfig();

        return $this->view('admin/fetch', [
            'running' => $job->isRunning(),
            'status' => $job->status(),
            'log' => $job->logTail(60),
            'flash' => Flash::pull(),
        ]);
    }
}
