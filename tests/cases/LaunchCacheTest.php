<?php

declare(strict_types=1);

use DropTime\Http\Access;
use DropTime\Http\LaunchCache;
use DropTime\Tests\Assert;

/**
 * アプリを開き直したときに出す「前回の画面」として取っておいてよい画面（src/Http/LaunchCache.php）。
 */
return [
    '保護者の画面の GET で成功したものだけ取っておく' => static function (): void {
        Assert::true(LaunchCache::allows(Access::PARENT, 'GET', 200, false, false));
    },

    'ログイン前の画面・管理画面は取っておかない' => static function (): void {
        Assert::false(LaunchCache::allows(Access::PUBLIC, 'GET', 200, false, false), 'ログイン前');
        Assert::false(LaunchCache::allows(Access::ADMIN, 'GET', 200, false, false), '管理画面');
    },

    '送信・転送・失敗は取っておかない' => static function (): void {
        Assert::false(LaunchCache::allows(Access::PARENT, 'POST', 200, false, false), 'POST');
        Assert::false(LaunchCache::allows(Access::PARENT, 'GET', 302, false, false), '転送');
        Assert::false(LaunchCache::allows(Access::PARENT, 'GET', 404, false, false), '見つからない');
    },

    '利用者の画面を試している間・テスト時刻の間は取っておかない' => static function (): void {
        Assert::false(LaunchCache::allows(Access::PARENT, 'GET', 200, true, false), '試している間');
        Assert::false(LaunchCache::allows(Access::PARENT, 'GET', 200, false, true), 'テスト時刻');
    },

    '消す合図は 1 回だけ受け取れる' => static function (): void {
        $saved = $_SESSION ?? [];
        $_SESSION = [];

        try {
            Assert::false(LaunchCache::pullClear());
            LaunchCache::requestClear();
            Assert::true(LaunchCache::pullClear());
            Assert::false(LaunchCache::pullClear());
        } finally {
            $_SESSION = $saved;
        }
    },
];
