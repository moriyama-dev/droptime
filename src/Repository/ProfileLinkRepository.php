<?php

declare(strict_types=1);

namespace DropTime\Repository;

use DropTime\Db\Database;
use DropTime\Support\Clock;
use DropTime\Support\LinkToken;

/**
 * 引き継ぎリンク（別の端末で開くと、同じお気に入りで使い始められるリンク）の記録。
 *
 * 合い札そのものは持たず、SHA-256 だけを持つ。時刻は epoch 秒（MySQL の time_zone に左右されない）。
 */
final class ProfileLinkRepository
{
    /** 期限が切れてからこの秒数たった記録は片付ける。 */
    private const KEEP_AFTER_EXPIRY = 7 * 86400;

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * QR コード用とコピー用の 2 本を新しく作る。この入れ物の、まだ使われていない前のリンクは無効にする。
     *
     * @return array{qr: string, url: string} 合い札そのもの（保存されないので、返したこの 1 回しか分からない）
     */
    public function issue(int $profileId, ?int $now = null): array
    {
        $now ??= Clock::timestamp();
        $tokens = [];

        $this->db->transaction(function () use ($profileId, $now, &$tokens): void {
            $this->db->execute(
                'DELETE FROM profile_links WHERE (profile_id = :profile_id AND used_at IS NULL) OR expires_at < :old',
                ['profile_id' => $profileId, 'old' => $now - self::KEEP_AFTER_EXPIRY]
            );

            foreach (LinkToken::LIFETIME as $kind => $lifetime) {
                $token = LinkToken::generate();
                $this->db->execute(
                    'INSERT INTO profile_links (profile_id, token_hash, kind, created_at, expires_at)'
                    . ' VALUES (:profile_id, :token_hash, :kind, :created_at, :expires_at)',
                    [
                        'profile_id' => $profileId,
                        'token_hash' => LinkToken::hash($token),
                        'kind' => $kind,
                        'created_at' => $now,
                        'expires_at' => $now + $lifetime,
                    ]
                );
                $tokens[$kind] = $token;
            }
        });

        /** @var array{qr: string, url: string} $tokens */
        return $tokens;
    }

    /**
     * まだ使えるリンクなら、指している入れ物を返す（使われていない・期限内）。使用済みにはしない。
     * 開いた人に「使い始める」ボタンを出す前に確かめる。
     */
    public function peek(string $token, ?int $now = null): ?int
    {
        $profileId = $this->db->selectValue(
            'SELECT profile_id FROM profile_links WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > :now',
            ['token_hash' => LinkToken::hash($token), 'now' => $now ?? Clock::timestamp()]
        );

        return $profileId === null ? null : (int) $profileId;
    }

    /**
     * リンクを使う。使えれば使用済みにして、指している入れ物を返す。使えなければ null。
     * 同時に 2 回開かれても、使用済みにできた 1 回だけが通る。
     */
    public function consume(string $token, ?int $now = null): ?int
    {
        $now ??= Clock::timestamp();
        $hash = LinkToken::hash($token);

        $updated = $this->db->execute(
            'UPDATE profile_links SET used_at = :used_at'
            . ' WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > :now',
            ['used_at' => $now, 'token_hash' => $hash, 'now' => $now]
        );

        if ($updated !== 1) {
            return null;
        }

        $profileId = $this->db->selectValue(
            'SELECT profile_id FROM profile_links WHERE token_hash = :token_hash',
            ['token_hash' => $hash]
        );

        return $profileId === null ? null : (int) $profileId;
    }
}
