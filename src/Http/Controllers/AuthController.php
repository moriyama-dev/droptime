<?php

declare(strict_types=1);

namespace DropTime\Http\Controllers;

use DropTime\Http\Auth;
use DropTime\Http\Controller;
use DropTime\Http\HttpException;
use DropTime\Http\LoginThrottle;
use DropTime\Http\Preview;
use DropTime\Http\ProfileSession;
use DropTime\Http\Request;
use DropTime\Http\Response;
use DropTime\Repository\FavoriteRepository;
use DropTime\Support\Lang;

/**
 * ログイン。クラブ共通の合言葉ひとつだけで、ユーザー名は無い。
 * ログイン画面で「保護者・選手」か「管理者」かを選ぶ。管理者は管理用の合言葉で入り、そのまま管理画面へ移る。
 * 保護者・選手として入るときは、クラブの合言葉か管理用の合言葉のどちらでもよい（管理者が保護者の画面だけで入れるように）。
 * 保護者として入った後に管理画面のリンクから入る 2 段目（adminForm）も残す。
 */
final class AuthController extends Controller
{
    public const ROLE_PARENT = 'parent';
    public const ROLE_ADMIN = 'admin';

    public function form(Request $request): Response
    {
        if (Auth::isParent()) {
            return $this->redirectToRoute('home');
        }

        return $this->view('auth/login', [
            'error' => null,
            'next' => self::safeNext($request->queryString('next')),
            'role' => self::ROLE_PARENT,
        ]);
    }

    public function submit(Request $request): Response
    {
        $throttle = $this->throttle();
        $ip = $request->ipBinary();
        $next = self::safeNext($request->postString('next'));
        $role = $request->postString('role') === self::ROLE_ADMIN ? self::ROLE_ADMIN : self::ROLE_PARENT;

        $locked = $throttle->lockedSeconds($ip, LoginThrottle::SCOPE_PARENT);

        if ($locked > 0) {
            return $this->view('auth/login', [
                'error' => $this->lockMessage($locked),
                'next' => $next,
                'role' => $role,
            ], 429);
        }

        $config = $this->context->config;
        $passphrase = $request->postString('passphrase');

        $adminHash = $config->string('auth.admin_password_hash');
        $adminMatches = $adminHash !== '' && Auth::verifyPassphrase($adminHash, $passphrase);
        // 利用者の画面を試している間は、管理用の合言葉でも保護者として入る（管理者の権限は試しの外だけ）。
        $isAdmin = $role === self::ROLE_ADMIN && $adminMatches && !Preview::active();
        $ok = $role === self::ROLE_ADMIN
            ? $adminMatches
            : $adminMatches || Auth::verifyPassphrase($config->string('auth.password_hash'), $passphrase);

        if (!$ok) {
            $throttle->recordFailure($ip, LoginThrottle::SCOPE_PARENT);

            return $this->view('auth/login', [
                'error' => Lang::t('auth.wrong'),
                'next' => $next,
                'role' => $role,
            ], 401);
        }

        $throttle->recordSuccess($ip, LoginThrottle::SCOPE_PARENT);

        // 固定化攻撃を避けるため、権限を与える前に ID を作り直す。
        session_regenerate_id(true);
        Auth::forget(); // 前の権限を持ち越さない（管理者だった人が保護者として入り直すとき）
        Auth::grantParent();

        if ($isAdmin) {
            Auth::grantAdmin();

            return $this->redirectToRoute('admin.home');
        }

        if ($next !== '') {
            return Response::redirect($this->context->config->string('app.base_path', '') . $next);
        }

        // まだ選手を 1 人も登録していなければ、ホームではなく選手を探す画面へ直接案内する。
        if (!$this->hasFavorites()) {
            return $this->redirectToRoute('favorites');
        }

        return $this->redirectToRoute('home');
    }

    /** この端末（またはセッション）のお気に入りが 1 人以上いるか。 */
    private function hasFavorites(): bool
    {
        $favorites = new FavoriteRepository($this->context->db);
        ProfileSession::restore($favorites);
        $profileId = ProfileSession::currentId();

        return $profileId !== null && $favorites->favoritesOf($profileId) !== [];
    }

    /**
     * 管理画面用の 2 段目。クラブの合言葉を通過した人だけがここに来る。
     */
    public function adminForm(Request $request): Response
    {
        $this->ensureAdminEnabled();

        if (Preview::active()) {
            return $this->view('auth/admin-login', ['error' => Lang::t('preview.no_admin')]);
        }

        if (Auth::isAdmin()) {
            return $this->redirectToRoute('admin.home');
        }

        return $this->view('auth/admin-login', ['error' => null]);
    }

    public function adminSubmit(Request $request): Response
    {
        $this->ensureAdminEnabled();

        if (Preview::active()) {
            return $this->view('auth/admin-login', ['error' => Lang::t('preview.no_admin')]);
        }

        $throttle = $this->throttle();
        $ip = $request->ipBinary();

        $locked = $throttle->lockedSeconds($ip, LoginThrottle::SCOPE_ADMIN);

        if ($locked > 0) {
            return $this->view('auth/admin-login', ['error' => $this->lockMessage($locked)], 429);
        }

        $expected = $this->context->config->string('auth.admin_password_hash');

        if (!Auth::verifyPassphrase($expected, $request->postString('passphrase'))) {
            $throttle->recordFailure($ip, LoginThrottle::SCOPE_ADMIN);

            return $this->view('auth/admin-login', ['error' => Lang::t('auth.wrong')], 401);
        }

        $throttle->recordSuccess($ip, LoginThrottle::SCOPE_ADMIN);

        session_regenerate_id(true);
        Auth::grantAdmin();

        return $this->redirectToRoute('admin.home');
    }

    public function logout(Request $request): Response
    {
        Auth::forget();

        $_SESSION = [];

        // セッション Cookie も明示的に消す。
        $params = session_get_cookie_params();
        setcookie(session_name() ?: 'dt_session', '', [
            'expires' => 1,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_destroy();

        return $this->redirectToRoute('login');
    }

    /**
     * ログイン後の戻り先。オープンリダイレクトを防ぐため、
     * 自サイト内の絶対パスだけを通す。
     */
    public static function safeNext(string $next): string
    {
        if ($next === '' || !str_starts_with($next, '/')) {
            return '';
        }

        // '//example.com' と '/\example.com' はどちらも外部への遷移になる。
        if (str_starts_with($next, '//') || str_starts_with($next, '/\\')) {
            return '';
        }

        // 制御文字が混ざるものは弾く。
        if (preg_match('/[\x00-\x1f\x7f]/', $next) === 1) {
            return '';
        }

        return $next;
    }

    private function ensureAdminEnabled(): void
    {
        if ($this->context->config->string('auth.admin_password_hash') === '') {
            // 合言葉が未設定なら、管理画面は存在しないものとして扱う。
            throw HttpException::notFound('管理画面は無効です。');
        }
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

    private function lockMessage(int $seconds): string
    {
        $minutes = (int) ceil($seconds / 60);

        return Lang::t('auth.locked', max(1, $minutes));
    }
}
