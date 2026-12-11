<?php

declare(strict_types=1);

namespace DropTime\Http;

use DropTime\Support\Clock;

/**
 * 端末（ブラウザ）の目印。お気に入りの入れ物を、ログインとは別に端末へ結び付けるための Cookie。
 *
 * ログアウトや長期間（既定 365 日）の放置でセッションが切れても、この Cookie が残っていれば
 * 同じお気に入りに戻れる。値はランダムな 64 桁の 16 進で、DB には SHA-256 だけを置く。
 * 1 年もち、アクセスのたびに延びる。名前などの個人情報は含まない。
 */
final class DeviceCookie
{
    public const NAME = 'dt_device';
    private const LIFETIME = 365 * 86400;

    private static string $path = '/';
    private static bool $secure = true;
    /** Cookie の名前。管理者が「はじめての人」として試している間だけ別の名前になる（Preview）。 */
    private static string $name = self::NAME;

    public static function configure(string $path, bool $secure, string $name = self::NAME): void
    {
        self::$path = $path;
        self::$secure = $secure;
        self::$name = $name;
    }

    public static function token(): ?string
    {
        $value = $_COOKIE[self::$name] ?? null;

        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', $value) === 1 ? $value : null;
    }

    public static function hash(): ?string
    {
        $token = self::token();

        return $token === null ? null : hash('sha256', $token);
    }

    /** 新しい目印を発行して、その SHA-256 を返す。 */
    public static function issue(): string
    {
        $token = bin2hex(random_bytes(32));
        self::send($token, Clock::timestamp() + self::LIFETIME);
        $_COOKIE[self::$name] = $token;

        return hash('sha256', $token);
    }

    /** 有効期限を 1 年先へ延ばす。 */
    public static function extend(): void
    {
        $token = self::token();

        if ($token !== null) {
            self::send($token, Clock::timestamp() + self::LIFETIME);
        }
    }

    public static function forget(): void
    {
        self::send('', 1);
        unset($_COOKIE[self::$name]);
    }

    private static function send(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie(self::$name, $value, [
            'expires' => $expires,
            'path' => self::$path,
            'secure' => self::$secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
