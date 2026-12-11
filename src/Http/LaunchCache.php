<?php

declare(strict_types=1);

namespace DropTime\Http;

/**
 * アプリを開き直したときに、前回の画面をすぐ出すための印（public/sw.js・public/assets/app.js）。
 *
 * iPhone のホーム画面のアプリは、閉じると次に開くときに最初から起動し直し、画面が出るまで待たされる
 * （2026-12-11 Yoshi の実機で Wi-Fi でも約 5 秒、真っ暗）。そこで Service Worker が、開き直したとき
 * （ほかに画面が 1 つも開いていないとき）だけ取っておいた前回の画面を先に出し、裏で最新を取って差し替える。
 * アプリの中での移動は、これまでどおり毎回最新を取る。
 *
 * 取っておいてよい画面には、サーバーがこのヘッダーを付ける。付けるのは保護者の画面の GET で成功したものだけ。
 * ログイン前の画面・管理画面・利用者の画面を試している間・テスト時刻を使っている間は付けない。
 * ログインしていない画面などでは、取っておいたものを消す合図を出す（templates/layout.php の data-dt-cache）。
 */
final class LaunchCache
{
    public const HEADER = 'X-DT-Launch-Cache';

    /** 消す合図をセッションに残すキー（「この端末のお気に入りを消す」のあと）。 */
    private const CLEAR_KEY = 'launch_cache.clear';

    public static function allows(Access $access, string $method, int $status, bool $preview, bool $testClock): bool
    {
        return $access === Access::PARENT && $method === 'GET' && $status === 200 && !$preview && !$testClock;
    }

    /** この応答は取っておかない（1 回しか見せない引き継ぎのコードやリンクが載っている画面）。 */
    private static bool $skip = false;

    public static function skipThisResponse(): void
    {
        self::$skip = true;
    }

    public static function skipped(): bool
    {
        return self::$skip;
    }

    /** 次に出す画面で、この端末に取っておいた画面を消させる。 */
    public static function requestClear(): void
    {
        $_SESSION[self::CLEAR_KEY] = true;
    }

    /** 消す合図を受け取る（1 回だけ）。 */
    public static function pullClear(): bool
    {
        $clear = ($_SESSION[self::CLEAR_KEY] ?? false) === true;
        unset($_SESSION[self::CLEAR_KEY]);

        return $clear;
    }
}
