<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Feedback\FeedbackRepository;
use DropTime\Http\Controller;
use DropTime\Http\Flash;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Push\PushRepository;
use DropTime\Push\TestNotice;
use DropTime\Push\WebPush;
use DropTime\Support\Lang;

/**
 * 管理画面の「フィードバック」（/admin/feedback）。
 *
 *   - 届いたご意見の一覧（新しい順）。開いたら既読にする。対応済みの印を付け外しできる。
 *   - 届いたことを携帯へ知らせる端末の切り替え（通知の仕組みは bin/push-notify.php）。
 *
 * 消す操作は置かない（利用者のデータ。CLAUDE.md の「利用者が登録した情報を消さない」）。
 */
final class AdminFeedbackController extends Controller
{
    public function index(Request $request): Response
    {
        $feedback = new FeedbackRepository($this->context->db);
        $items = $feedback->latest();
        $feedback->markAllRead(); // 一覧を組み立てたあとで既読にする（この回は「新着」の印が出る）

        $targets = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'hash' => (string) $row['endpoint_hash'],
            'relay' => TestNotice::relayName((string) $row['endpoint']),
            'created_at' => (string) $row['created_at'],
        ], (new PushRepository($this->context->db))->feedbackAlertTargets());

        return $this->view('admin/feedback', [
            'flash' => Flash::pull(),
            'items' => $items,
            'targets' => $targets,
            'vapidPublic' => WebPush::publicKeyFor($this->context->config->string('push.vapid_private', '')),
        ]);
    }

    /** 対応済みの印を付ける・外す。 */
    public function done(Request $request): Response
    {
        $id = $request->intParam('feedback');

        if ($id > 0) {
            (new FeedbackRepository($this->context->db))->setDone($id, $request->postString('done') === '1');
        }

        return $this->redirectToRoute('admin.feedback');
    }

    /**
     * 届いたことを知らせる端末を切り替える。
     * 「この端末」は、ブラウザが持つ通知の宛先（endpoint）で見つける（public/assets/app.js が送る）。
     * 一覧の「やめる」は、登録の番号で外す。
     */
    public function alerts(Request $request): Response
    {
        $pushes = new PushRepository($this->context->db);
        $on = $request->postString('on') === '1';
        $id = (int) $request->postString('subscription');

        if ($id <= 0) {
            $row = $pushes->findByEndpoint($request->postString('endpoint'));
            $id = $row === null ? 0 : (int) $row['id'];
        }

        if ($id <= 0) {
            Flash::error(Lang::t('feedback.admin_alert_no_device'));

            return $this->redirectToRoute('admin.feedback');
        }

        $pushes->setFeedbackAlerts($id, $on);
        Flash::success(Lang::t($on ? 'feedback.admin_alert_on_done' : 'feedback.admin_alert_off_done', $id));

        return $this->redirectToRoute('admin.feedback');
    }
}
