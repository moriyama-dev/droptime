<?php

declare(strict_types=1);

namespace DropTime\Http;

use DropTime\Db\Database;
use DropTime\Support\Clock;

/**
 * 管理者が「利用者の画面」を試すための切り替え（管理画面の「利用者の画面を試す」）。
 *
 * 同じブラウザのまま、別の名前の Cookie（セッション・端末の目印）に切り替えて動かす。
 * ふだんの Cookie（dt_session・dt_device）には触らないので、試し終えれば管理者のログインと
 * お気に入りにそのまま戻る。試している間は管理者の権限を持たない（Auth が見る）。
 *
 * - はじめての人（new）: ログインしていない・お気に入りの無い状態から始まる。端末の目印も別にする。
 *   ここで作ったお気に入りの入れ物には印（profiles.is_preview）を付け、終えるときと次に始めるときに消す。
 * - ログイン済みの人（member）: 保護者としてログインした状態から始まる。お気に入りは管理者がふだん使っている
 *   ものをそのまま使う（端末の目印もふだんのもの）。変えれば本物も変わる。
 *
 * 試している間は、通知の登録・解除・テストを受け付けない（PushController）。通知の登録は端末ごとに 1 つで、
 * 試しの入れ物に付け替わると、終えるときに管理者のふだんの通知まで消えてしまうため。
 */
final class Preview
{
    public const MODE_NEW = 'new';
    public const MODE_MEMBER = 'member';
    public const MODES = [self::MODE_NEW, self::MODE_MEMBER];

    /** 試している印。値はモード。 */
    public const COOKIE = 'dt_preview';
    /** 試している間のセッションの Cookie の名前。 */
    public const SESSION_COOKIE = 'dt_preview_session';
    /** はじめての人として試している間の、端末の目印の Cookie の名前。 */
    public const DEVICE_COOKIE = 'dt_preview_device';

    /** 試しの Cookie はこの秒数で切れる（閉じ忘れても翌日にはふだんの画面に戻る）。開くたびに延びる。 */
    public const LIFETIME = 12 * 3600;

    private static string $path = '/';
    private static bool $secure = true;

    public static function configure(string $path, bool $secure): void
    {
        self::$path = $path;
        self::$secure = $secure;
    }

    /** 今試しているモード。試していなければ null。 */
    public static function mode(): ?string
    {
        $value = $_COOKIE[self::COOKIE] ?? null;

        return is_string($value) && in_array($value, self::MODES, true) ? $value : null;
    }

    public static function active(): bool
    {
        return self::mode() !== null;
    }

    public static function isNew(): bool
    {
        return self::mode() === self::MODE_NEW;
    }

    public static function sessionName(): string
    {
        return self::active() ? self::SESSION_COOKIE : 'dt_session';
    }

    public static function deviceCookieName(): string
    {
        return self::isNew() ? self::DEVICE_COOKIE : DeviceCookie::NAME;
    }

    /** はじめての人として試したときの端末の目印（SHA-256）。今のモードに関係なく Cookie から読む。 */
    public static function previewDeviceHash(): ?string
    {
        $value = $_COOKIE[self::DEVICE_COOKIE] ?? null;

        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', $value) === 1 ? hash('sha256', $value) : null;
    }

    /**
     * 管理者のセッションから、試しのセッションへ切り替える（同じリクエストの中で）。
     * 前に試したセッションは DB から消し、新しいセッションを空から作る。
     *
     * @param int|null $profileId ログイン済みの人として試すときに使う、管理者のお気に入りの入れ物
     */
    public static function begin(string $mode, ?int $profileId, Database $db): void
    {
        self::destroyPreviewSession($db);

        session_write_close();
        session_name(self::SESSION_COOKIE);
        unset($_COOKIE[self::SESSION_COOKIE], $_COOKIE[self::DEVICE_COOKIE]);
        session_id(session_create_id() ?: bin2hex(random_bytes(32)));
        session_start();
        $_SESSION = [];

        if ($mode === self::MODE_MEMBER) {
            Auth::grantParent();

            if ($profileId !== null) {
                ProfileSession::adopt($profileId);
            }
        }

        $expires = Clock::timestamp() + self::LIFETIME;
        self::send(self::SESSION_COOKIE, (string) session_id(), $expires);
        self::send(self::COOKIE, $mode, $expires);
        self::send(self::DEVICE_COOKIE, '', 1);
        $_COOKIE[self::COOKIE] = $mode;
    }

    /** 試しを終える。試しのセッションを消し、試しの Cookie を全部消す。ふだんの Cookie には触らない。 */
    public static function finish(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && session_name() === self::SESSION_COOKIE) {
            $_SESSION = [];
            session_destroy();
        }

        foreach ([self::COOKIE, self::SESSION_COOKIE, self::DEVICE_COOKIE] as $name) {
            self::send($name, '', 1);
            unset($_COOKIE[$name]);
        }
    }

    /** 試している間、開くたびに期限を延ばす。 */
    public static function extend(): void
    {
        $mode = self::mode();

        if ($mode !== null) {
            self::send(self::COOKIE, $mode, Clock::timestamp() + self::LIFETIME);
        }
    }

    private static function destroyPreviewSession(Database $db): void
    {
        $old = $_COOKIE[self::SESSION_COOKIE] ?? null;

        if (is_string($old) && preg_match('/^[a-f0-9]{64}$/', $old) === 1) {
            $db->execute('DELETE FROM auth_sessions WHERE id = :id', ['id' => $old]);
        }
    }

    private static function send(string $name, string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        setcookie($name, $value, [
            'expires' => $expires,
            'path' => self::$path,
            'secure' => self::$secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
