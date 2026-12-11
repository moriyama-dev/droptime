<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Http\Controller;
use DropTime\Http\Flash;
use DropTime\Http\LaunchCache;
use DropTime\Http\LinkClaim;
use DropTime\Http\LoginThrottle;
use DropTime\Http\ProfileSession;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Repository\FavoriteRepository;
use DropTime\Repository\ProfileLinkRepository;
use DropTime\Repository\SwimmerRepository;
use DropTime\Support\Lang;
use DropTime\Support\LinkToken;
use DropTime\Support\QrCode;
use DropTime\Support\TransferCode;

/**
 * お気に入りの管理と、端末間の引き継ぎ。
 *
 * お気に入りは「プロフィール」に紐づく。プロフィールはアカウントではなく、
 * 引き継ぎコードの SHA-256 だけを持つ軽い入れ物。
 *
 * 別の端末へ引き継ぐ方法は 2 つ。
 * - 引き継ぎリンク（issueLink）: QR コードとコピー用のリンク。別の端末で開くと、合言葉もコードも入れずに
 *   同じお気に入りで使い始められる（開く側は LinkController）。
 * - 引き継ぎコード（issueCode・claim）: 10 文字のコードを、別の端末でログインしてから手で入力する。
 */
final class FavoritesController extends Controller
{
    /** 発行直後のコードを 1 回だけ表示するためのセッションキー。 */
    private const ISSUED_CODE_KEY = 'favorites.issued_code';
    /** 作った直後の引き継ぎリンク（QR コード用・コピー用の合い札）を 1 回だけ表示するためのセッションキー。 */
    private const ISSUED_LINK_KEY = 'favorites.issued_link';
    /** 1 人目を登録した直後に、次に見るところを 1 回だけ案内するためのセッションキー。 */
    private const FIRST_ADDED_KEY = 'favorites.first_added';

    public function index(Request $request): Response
    {
        $favorites = $this->favorites();
        $profileId = ProfileSession::currentId();

        $query = trim($request->queryString('q'));
        $search = $query !== ''
            ? $this->swimmers()->search($query, 30, $this->clubCode())
            : ['exact' => true, 'swimmers' => []];

        $issuedCode = $_SESSION[self::ISSUED_CODE_KEY] ?? null;
        $issuedLink = $this->issuedLink($request, $_SESSION[self::ISSUED_LINK_KEY] ?? null);
        $firstAdded = ($_SESSION[self::FIRST_ADDED_KEY] ?? false) === true;
        unset($_SESSION[self::ISSUED_CODE_KEY], $_SESSION[self::ISSUED_LINK_KEY], $_SESSION[self::FIRST_ADDED_KEY]);

        // 1 回しか見せないコードやリンクが載った画面は、開き直したときに出す「前回の画面」として取っておかない。
        if (is_string($issuedCode) || $issuedLink !== null) {
            LaunchCache::skipThisResponse();
        }
        $favoriteSwimmers = $profileId !== null ? $favorites->favoritesOf($profileId) : [];

        return $this->view('parent/favorites', [
            'favoriteSwimmers' => $favoriteSwimmers,
            'firstAdded' => $firstAdded,
            // まだ 1 人もいない人への案内で、大会データが無くて検索できないことを伝えるため。
            'hasMeets' => $favoriteSwimmers !== [] || $this->context->db->selectValue('SELECT 1 FROM meets LIMIT 1') !== null,
            'maxFavorites' => self::maxFavorites($this->context->config),
            'query' => $query,
            'searchResults' => $search['swimmers'],
            'searchExact' => $search['exact'],
            'issuedCode' => is_string($issuedCode) ? $issuedCode : null,
            'issuedLink' => $issuedLink,
            'flash' => Flash::pull(),
        ]);
    }

    /**
     * 入力中の候補（Google の検索枠のように、打つたびに出す）。public/assets/app.js が呼ぶ。
     */
    public function suggest(Request $request): Response
    {
        $query = trim($request->queryString('q'));
        $search = $query !== ''
            ? $this->swimmers()->search($query, 8, $this->clubCode())
            : ['exact' => true, 'swimmers' => []];

        $profileId = ProfileSession::currentId();
        $favoriteIds = $profileId !== null ? array_flip($this->favorites()->favoriteIdsOf($profileId)) : [];
        $items = [];

        foreach ($search['swimmers'] as $swimmer) {
            $meta = [];

            if ($swimmer['birth_year'] !== null) {
                $meta[] = Lang::t('common.born', (int) $swimmer['birth_year']);
            }

            if ($swimmer['team_name'] !== null) {
                $meta[] = (string) $swimmer['team_name'];
            }

            $items[] = [
                'id' => (int) $swimmer['id'],
                'name' => (string) $swimmer['full_name'],
                'meta' => implode(' ・ ', $meta),
                'favorite' => isset($favoriteIds[(int) $swimmer['id']]),
            ];
        }

        return new Response((string) json_encode([
            'query' => $query,
            'exact' => $search['exact'],
            'full' => count($favoriteIds) >= self::maxFavorites($this->context->config),
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function add(Request $request): Response
    {
        $swimmerId = (int) $request->postString('swimmer_id');
        $swimmer = $this->swimmers()->find($swimmerId);

        if ($swimmer === null) {
            Flash::error(Lang::t('fl.swimmer_missing'));

            return $this->back($request);
        }

        $favorites = $this->favorites();
        $profileId = ProfileSession::ensure($favorites);
        $currentIds = $favorites->favoriteIdsOf($profileId);
        $max = self::maxFavorites($this->context->config);

        // 上限は新しく足すときだけ見る（登録済みの選手をもう一度押しても弾かない）。
        if (!in_array($swimmerId, $currentIds, true) && count($currentIds) >= $max) {
            Flash::error(Lang::t('fl.fav_full', $max));

            return $this->back($request);
        }

        $favorites->add($profileId, $swimmerId);
        $favorites->touch($profileId);

        if ($currentIds === []) {
            $_SESSION[self::FIRST_ADDED_KEY] = true;
        }

        Flash::success(Lang::t('fl.fav_added', (string) $swimmer['full_name']));

        return $this->back($request);
    }

    public function remove(Request $request): Response
    {
        $profileId = ProfileSession::currentId();

        if ($profileId !== null) {
            $this->favorites()->remove($profileId, (int) $request->postString('swimmer_id'));
            Flash::success(Lang::t('fl.fav_removed'));
        }

        return $this->back($request);
    }

    /**
     * 引き継ぎコードの発行。前のコードは無効になる。
     * コードは保存されないため、この直後の 1 回しか表示できない。
     */
    public function issueCode(Request $request): Response
    {
        $favorites = $this->favorites();
        $profileId = ProfileSession::ensure($favorites);

        $code = TransferCode::generate();
        $favorites->setKeyHash($profileId, TransferCode::hash($code));
        $favorites->touch($profileId);

        $_SESSION[self::ISSUED_CODE_KEY] = TransferCode::pretty($code);

        return $this->redirectToRoute('favorites');
    }

    /**
     * 引き継ぎリンクを作る（QR コード用と、コピーして自分に送る用の 2 本）。
     * 前に作って、まだ使っていないリンクは無効になる。合い札は保存されないため、この直後の 1 回しか表示できない。
     */
    public function issueLink(Request $request): Response
    {
        $favorites = $this->favorites();
        $profileId = ProfileSession::currentId();

        // 送るお気に入りが無ければ作らない（空の入れ物へ引き継いでも意味が無い）。
        if ($profileId === null || !$favorites->profileExists($profileId) || $favorites->favoriteIdsOf($profileId) === []) {
            Flash::error(Lang::t('fl.link_empty'));

            return $this->redirectToRoute('favorites');
        }

        $_SESSION[self::ISSUED_LINK_KEY] = (new ProfileLinkRepository($this->context->db))->issue($profileId);
        $favorites->touch($profileId);

        return $this->redirectToRoute('favorites');
    }

    /**
     * 作った直後のリンクを、画面に出す形（QR コードの SVG と、コピー用のアドレス）にする。
     *
     * @return array{qrSvg: ?string, url: string, qrMinutes: int, urlHours: int}|null
     */
    private function issuedLink(Request $request, mixed $tokens): ?array
    {
        if (!is_array($tokens)
            || !is_string($tokens[LinkToken::KIND_QR] ?? null) || !LinkToken::isValid($tokens[LinkToken::KIND_QR])
            || !is_string($tokens[LinkToken::KIND_URL] ?? null) || !LinkToken::isValid($tokens[LinkToken::KIND_URL])) {
            return null;
        }

        try {
            $qrSvg = QrCode::svg($this->linkUrl($request, $tokens[LinkToken::KIND_QR]), Lang::t('fav.link_qr_alt'));
        } catch (\InvalidArgumentException) {
            $qrSvg = null; // アドレスが長すぎて QR コードに入らない設置先。コピー用のリンクだけを出す。
        }

        return [
            'qrSvg' => $qrSvg,
            'url' => $this->linkUrl($request, $tokens[LinkToken::KIND_URL]),
            'qrMinutes' => intdiv(LinkToken::LIFETIME[LinkToken::KIND_QR], 60),
            'urlHours' => intdiv(LinkToken::LIFETIME[LinkToken::KIND_URL], 3600),
        ];
    }

    /**
     * 引き継ぎリンクの完全なアドレス。
     * 本番では設定（app.home_url）のホストを使う。Host ヘッダーは送る側が自由に書けるので使わない。
     */
    private function linkUrl(Request $request, string $token): string
    {
        $config = $this->context->config;
        $path = $config->string('app.base_path', '') . $this->context->router->url('link.show', ['token' => $token]);

        if ($config->isDev()) {
            return $request->devOrigin() . $path;
        }

        $home = parse_url($config->string('app.home_url', 'https://droptime.takumi.ca/'));
        $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? 'droptime.takumi.ca')
            . (isset($home['port']) ? ':' . $home['port'] : '');

        return $origin . $path;
    }

    /**
     * 別の端末で発行されたコードを入力して、そのプロフィールに繋ぎ直す。
     * コードの代わりに、引き継ぎリンクを貼り付けてもよい（ホーム画面に追加したアプリの中で使うとき）。
     * コードの総当たりを防ぐため、ログインと同じレート制限をかける。
     */
    public function claim(Request $request): Response
    {
        $throttle = $this->throttle();
        $ip = $request->ipBinary();

        $locked = $throttle->lockedSeconds($ip, 'claim');

        if ($locked > 0) {
            Flash::error(Lang::t('auth.locked', max(1, (int) ceil($locked / 60))));

            return $this->redirectToRoute('favorites');
        }

        $code = $request->postString('code');
        $favorites = $this->favorites();

        // 引き継ぎリンク（またはその合い札）が貼り付けられたとき。
        if (LinkToken::extract($code) !== null) {
            $count = LinkClaim::run($code, new ProfileLinkRepository($this->context->db), $favorites);

            if ($count === null) {
                $throttle->recordFailure($ip, 'claim');
                Flash::error(Lang::t('link.invalid'));

                return $this->redirectToRoute('favorites');
            }

            $throttle->recordSuccess($ip, 'claim');
            Flash::success(Lang::t('fl.link_claimed', $count));

            return $this->redirectToRoute('favorites');
        }

        $profileId = TransferCode::normalize($code) === ''
            ? null
            : $favorites->findProfileByKeyHash(TransferCode::hash($code));

        if ($profileId === null) {
            $throttle->recordFailure($ip, 'claim');
            Flash::error(Lang::t('fl.code_wrong'));

            return $this->redirectToRoute('favorites');
        }

        $throttle->recordSuccess($ip, 'claim');
        ProfileSession::bind($profileId, $favorites);
        $favorites->touch($profileId);

        $count = count($favorites->favoriteIdsOf($profileId));
        Flash::success(Lang::t('fl.claimed', $count));

        return $this->redirectToRoute('favorites');
    }

    /** 「この端末のお気に入りを消す」。共用の端末で、次に使う人へ残さないため。 */
    public function forget(Request $request): Response
    {
        ProfileSession::forget($this->favorites());
        // 共用の端末で消したときに、開き直すと前の画面（選手の名前）が一瞬出ないようにする。
        LaunchCache::requestClear();
        Flash::success(Lang::t('fl.fav_forgotten'));

        return $this->redirectToRoute('favorites');
    }

    /** 1 家族が登録できる選手の数。お気に入り画面と選手の画面で共用。 */
    public static function maxFavorites(\DropTime\Support\Config $config): int
    {
        return max(1, $config->int('favorites.max', FavoriteRepository::DEFAULT_MAX));
    }

    private function swimmers(): SwimmerRepository
    {
        return new SwimmerRepository($this->context->db);
    }

    /** 自分のクラブ（同点のとき上に出す）。config の fetch.club_code。 */
    private function clubCode(): string
    {
        return $this->context->config->string('fetch.club_code', '');
    }

    private function favorites(): FavoriteRepository
    {
        return new FavoriteRepository($this->context->db);
    }

    private function throttle(): LoginThrottle
    {
        $config = $this->context->config;

        return new LoginThrottle(
            $this->context->db,
            $config->int('auth.lockout.max_attempts', 10),
            $config->int('auth.lockout.window_minutes', 15),
            $config->int('auth.lockout.lock_minutes', 15),
        );
    }

    /**
     * 操作元の画面に戻す。自サイト内のパスだけを受け付ける。
     */
    private function back(Request $request): Response
    {
        $back = AuthController::safeNext($request->postString('back'));

        if ($back !== '') {
            return Response::redirect($this->context->config->string('app.base_path', '') . $back);
        }

        return $this->redirectToRoute('favorites');
    }
}
