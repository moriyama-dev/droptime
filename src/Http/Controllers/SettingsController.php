<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Feedback\FeedbackForm;
use DropTime\Feedback\FeedbackRepository;
use DropTime\Http\Auth;
use DropTime\Http\Controller;
use DropTime\Http\Flash;
use DropTime\Http\ProfileSession;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Http\TransferIssued;
use DropTime\Repository\FavoriteRepository;
use DropTime\Support\Clock;
use DropTime\Support\IssueReport;
use DropTime\Support\Lang;

/**
 * 「設定」タブ。他の家族に伝えるためのログインの合言葉・端末の引き継ぎ（お気に入りを別の端末へ）・
 * ホーム画面に追加する手順・ご意見を送る。引き継ぎの操作そのものは FavoritesController が受ける。
 */
final class SettingsController extends Controller
{
    /** 送った時刻を覚えておくセッションの鍵（1 時間の上限に使う）。 */
    private const SENT_KEY = 'feedback_sent';

    /** 全体で 1 時間に受け付ける数。超えたら少し待ってもらう。 */
    private const GLOBAL_PER_HOUR = 60;

    public function index(Request $request): Response
    {
        $config = $this->context->config;

        $issued = TransferIssued::pull($this->context, $request);
        $profileId = ProfileSession::currentId();

        return $this->view('parent/settings', [
            'sharePassphrase' => Auth::sharablePassphrase(
                $config->string('auth.share_passphrase'),
                $config->string('auth.password_hash'),
            ),
            'flash' => Flash::pull(),
            // 端末の引き継ぎ。お気に入りが 1 人もいなければ、送る側は出さず受け取る側だけを出す。
            'hasFavorites' => $profileId !== null
                && (new FavoriteRepository($this->context->db))->favoriteIdsOf($profileId) !== [],
            'issuedCode' => $issued['code'],
            'issuedLink' => $issued['link'],
        ]);
    }

    /** ご意見を受け取る。名前・連絡先は受け取らない。 */
    public function feedback(Request $request): Response
    {
        $form = FeedbackForm::parse($request->post);

        if ($form === null) {
            Flash::error(Lang::t('feedback.need_mood'));

            return $this->back();
        }

        $now = Clock::timestamp();
        $times = FeedbackForm::recent(array_map('intval', (array) ($_SESSION[self::SENT_KEY] ?? [])), $now);
        $repository = new FeedbackRepository($this->context->db);

        if (count($times) >= FeedbackForm::PER_HOUR || $repository->countLastHour() >= self::GLOBAL_PER_HOUR) {
            Flash::error(Lang::t('feedback.too_many'));

            return $this->back();
        }

        $repository->add(
            $form,
            Lang::current(),
            FeedbackForm::device((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
            IssueReport::readVersion(),
        );

        $times[] = $now;
        $_SESSION[self::SENT_KEY] = $times;
        Flash::success(Lang::t('feedback.thanks'));

        return $this->back();
    }

    private function back(): Response
    {
        $base = $this->context->config->string('app.base_path', '');

        return Response::redirect($base . $this->context->router->url('settings') . '#feedback');
    }
}
