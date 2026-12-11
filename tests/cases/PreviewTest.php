<?php

declare(strict_types=1);

use DropTime\Db\Database;
use DropTime\Http\Preview;
use DropTime\Repository\FavoriteRepository;
use DropTime\Support\Config;
use DropTime\Tests\Assert;

/**
 * 管理者が利用者の画面を試す仕組み（src/Http/Preview.php）。
 * 後片付けで消えるのは試しの印の付いた入れ物だけで、利用者の入れ物には触れないこと。
 * DB の部分は開発 DB に接続できる環境でだけ走る。
 */
$withCookies = static function (array $cookies, callable $test): void {
    $saved = $_COOKIE;
    $_COOKIE = $cookies;

    try {
        $test();
    } finally {
        $_COOKIE = $saved;
    }
};

$withDb = static function (callable $test): void {
    $configPath = APP_ROOT . '/config/config.php';

    if (!is_file($configPath)) {
        return;
    }

    try {
        Config::load($configPath);
        $db = Database::instance();
        $db->selectValue('SELECT 1');
    } catch (Throwable) {
        return;
    }

    $test($db);
};

return [
    'ふだんは試していない（ふだんの Cookie の名前を使う）' => static function () use ($withCookies): void {
        $withCookies([], static function (): void {
            Assert::null(Preview::mode());
            Assert::same('dt_session', Preview::sessionName());
            Assert::same('dt_device', Preview::deviceCookieName());
        });
    },

    'はじめての人として試している間は、セッションも端末の目印も別の名前' => static function () use ($withCookies): void {
        $withCookies([Preview::COOKIE => 'new'], static function (): void {
            Assert::same(Preview::MODE_NEW, Preview::mode());
            Assert::same(Preview::SESSION_COOKIE, Preview::sessionName());
            Assert::same(Preview::DEVICE_COOKIE, Preview::deviceCookieName());
        });
    },

    'ログイン済みの人として試している間は、端末の目印（お気に入り）はふだんのもの' => static function () use ($withCookies): void {
        $withCookies([Preview::COOKIE => 'member'], static function (): void {
            Assert::same(Preview::SESSION_COOKIE, Preview::sessionName());
            Assert::same('dt_device', Preview::deviceCookieName());
        });
    },

    '知らない値の印は無視する' => static function () use ($withCookies): void {
        $withCookies([Preview::COOKIE => 'admin'], static function (): void {
            Assert::null(Preview::mode());
            Assert::same('dt_session', Preview::sessionName());
        });
    },

    '試している間は管理者の権限を持たない' => static function () use ($withCookies): void {
        $saved = $_SESSION ?? [];
        $_SESSION = ['auth.admin' => true, 'auth.admin_seen' => time()];

        try {
            $withCookies([Preview::COOKIE => 'member'], static function (): void {
                Assert::false(DropTime\Http\Auth::isAdmin(), '試している間');
            });
            $withCookies([], static function (): void {
                Assert::true(DropTime\Http\Auth::isAdmin(), 'ふだん');
            });
        } finally {
            $_SESSION = $saved;
        }
    },

    '後片付けは試しの入れ物だけを消し、利用者の入れ物は残す' => static function () use ($withDb): void {
        $withDb(static function (Database $db): void {
            $favorites = new FavoriteRepository($db);
            $real = $favorites->createProfile();
            $preview = $favorites->createProfile(true);
            $device = hash('sha256', 'zzpreviewtest-device');
            $favorites->linkDevice($device, $preview);

            try {
                $favorites->deletePreviewProfiles($device);

                Assert::true($favorites->profileExists($real), '利用者の入れ物は残る');
                Assert::false($favorites->profileExists($preview), '試しの入れ物は消える');
                Assert::null($favorites->profileForDevice($device), '試しの端末の結び付けも消える');
            } finally {
                $db->execute('DELETE FROM profiles WHERE id IN (:a, :b)', ['a' => $real, 'b' => $preview]);
            }
        });
    },
];
