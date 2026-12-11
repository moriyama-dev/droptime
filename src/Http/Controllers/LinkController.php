<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Http\Auth;
use DropTime\Http\Controller;
use DropTime\Http\DeviceCookie;
use DropTime\Http\Flash;
use DropTime\Http\LinkClaim;
use DropTime\Http\LoginThrottle;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Repository\FavoriteRepository;
use DropTime\Repository\ProfileLinkRepository;
use DropTime\Support\Lang;
use DropTime\Support\LinkToken;

/**
 * 引き継ぎリンクを別の端末で開く。
 *
 * 携帯の「お気に入り」で作ったリンク（QR コード・コピーして送ったリンク）を iPad やパソコンで開くと、
 * 合言葉もコードも入れずに、携帯と同じお気に入りで使い始められる。
 *
 * 開いただけ（GET）ではリンクを使わない。メールやメッセージのアプリは届いたリンクを先読みすることがあり、
 * それで 1 回きりのリンクが無効になるのを防ぐため、画面のボタン（POST）を押したときに使う。
 */
final class LinkController extends Controller
{
    private const SCOPE = 'link';

    private const STATE_READY = 'ready';
    private const STATE_INVALID = 'invalid';
    private const STATE_LOCKED = 'locked';

    public function show(Request $request): Response
    {
        $throttle = $this->throttle();
        $ip = $request->ipBinary();
        $locked = $throttle->lockedSeconds($ip, self::SCOPE);

        if ($locked > 0) {
            return $this->page(self::STATE_LOCKED, 429, ['lockedMinutes' => max(1, (int) ceil($locked / 60))]);
        }

        $token = strtolower($request->param('token'));
        $profileId = LinkToken::isValid($token) ? $this->links()->peek($token) : null;

        if ($profileId === null) {
            $throttle->recordFailure($ip, self::SCOPE);

            return $this->page(self::STATE_INVALID, 410);
        }

        return $this->page(self::STATE_READY, 200, [
            'token' => $token,
            'replaces' => $this->favoritesReplaced($profileId),
        ]);
    }

    public function claim(Request $request): Response
    {
        $throttle = $this->throttle();
        $ip = $request->ipBinary();
        $locked = $throttle->lockedSeconds($ip, self::SCOPE);

        if ($locked > 0) {
            return $this->page(self::STATE_LOCKED, 429, ['lockedMinutes' => max(1, (int) ceil($locked / 60))]);
        }

        // 確かめる画面のボタン（token）か、ログイン画面に貼り付けたリンク（link）。
        $input = $request->postString('token') !== '' ? $request->postString('token') : $request->postString('link');
        $count = LinkClaim::run($input, $this->links(), $this->favorites());

        if ($count === null) {
            $throttle->recordFailure($ip, self::SCOPE);

            return $this->page(self::STATE_INVALID, 410);
        }

        $throttle->recordSuccess($ip, self::SCOPE);
        Flash::success(Lang::t('fl.link_claimed', $count));

        return $this->redirectToRoute('favorites');
    }

    /**
     * この端末に、リンクとは別のお気に入りがすでにあれば、その人数（引き継ぐと切り替わることを伝えるため）。
     * 端末の目印から数える。ログインしていなくても分かる。
     */
    private function favoritesReplaced(int $targetProfileId): int
    {
        $deviceHash = DeviceCookie::hash();

        if ($deviceHash === null) {
            return 0;
        }

        $favorites = $this->favorites();
        $current = $favorites->profileForDevice($deviceHash);

        return $current === null || $current === $targetProfileId ? 0 : count($favorites->favoriteIdsOf($current));
    }

    /** @param array<string, mixed> $data */
    private function page(string $state, int $status, array $data = []): Response
    {
        return $this->view('auth/link', $data + [
            'state' => $state,
            'token' => '',
            'replaces' => 0,
            'lockedMinutes' => 0,
            'isParent' => Auth::isParent(),
        ], $status);
    }

    private function links(): ProfileLinkRepository
    {
        return new ProfileLinkRepository($this->context->db);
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
}
