<?php

declare(strict_types=1);

namespace DropTime\Http;

use DropTime\Repository\FavoriteRepository;
use DropTime\Repository\ProfileLinkRepository;
use DropTime\Support\LinkToken;

/**
 * 引き継ぎリンクを使う（別の端末で作ったリンクを、この端末で開いたとき）。
 *
 * リンクは合言葉の代わりになる。使えれば、この端末を保護者としてログインさせ、
 * リンクを作った端末と同じお気に入りの入れ物に結び付ける。管理者の権限は与えない。
 * リンクは使った時点で無効になる（ProfileLinkRepository::consume）。
 */
final class LinkClaim
{
    /**
     * @param string $input リンク全体、または合い札だけ（貼り付けられた文字でもよい）
     * @return int|null 引き継いだお気に入りの人数。null は使えないリンク（期限切れ・使用済み・間違い）
     */
    public static function run(string $input, ProfileLinkRepository $links, FavoriteRepository $favorites): ?int
    {
        $token = LinkToken::extract($input);
        $profileId = $token === null ? null : $links->consume($token);

        if ($profileId === null || !$favorites->profileExists($profileId)) {
            return null;
        }

        if (!Auth::isParent()) {
            // 固定化攻撃を避けるため、権限を与える前に ID を作り直す（AuthController と同じ）。
            session_regenerate_id(true);
            Auth::grantParent();
        }

        ProfileSession::bind($profileId, $favorites);
        $favorites->touch($profileId);
        // この端末に取っておいた前の画面（前のお気に入りの名前）を出さない。
        LaunchCache::requestClear();

        return count($favorites->favoriteIdsOf($profileId));
    }
}
