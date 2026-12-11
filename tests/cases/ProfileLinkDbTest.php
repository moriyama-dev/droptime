<?php

declare(strict_types=1);

use DropTime\Db\Database;
use DropTime\Repository\FavoriteRepository;
use DropTime\Repository\ProfileLinkRepository;
use DropTime\Support\Config;
use DropTime\Support\LinkToken;
use DropTime\Tests\Assert;

/**
 * 引き継ぎリンクの記録（ProfileLinkRepository）。開発 DB に接続できる環境でだけ中身が走る。
 * config/config.php が無い、DB に繋がらない、表がまだ無い場合は何もせず成功する。
 *
 * テストで作った入れ物（profiles）は最後に必ず消す（リンクは外部キーで一緒に消える）。
 * 利用者の入れ物には触れない。
 */
$withDb = static function (callable $test): void {
    $configPath = APP_ROOT . '/config/config.php';

    if (!is_file($configPath)) {
        return;
    }

    try {
        Config::load($configPath);
        $db = Database::instance();
        $db->selectValue('SELECT 1 FROM profile_links LIMIT 1');
    } catch (Throwable) {
        return;
    }

    $favorites = new FavoriteRepository($db);
    $created = [];
    $make = static function () use ($favorites, &$created): int {
        return $created[] = $favorites->createProfile();
    };

    try {
        $test(new ProfileLinkRepository($db), $make, $db);
    } finally {
        foreach ($created as $id) {
            $db->execute('DELETE FROM profiles WHERE id = :id', ['id' => $id]);
        }
    }
};

return [
    '作ると QR 用とコピー用の 2 本ができ、どちらも元の入れ物を指す' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make): void {
            $profile = $make();
            $tokens = $links->issue($profile, 1_000_000);

            Assert::true(LinkToken::isValid($tokens['qr']) && LinkToken::isValid($tokens['url']));
            Assert::true($tokens['qr'] !== $tokens['url']);
            Assert::same($profile, $links->peek($tokens['qr'], 1_000_001));
            Assert::same($profile, $links->peek($tokens['url'], 1_000_001));
        });
    },
    '合い札そのものは保存しない（ハッシュだけ）' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make, Database $db): void {
            $profile = $make();
            $tokens = $links->issue($profile, 1_000_000);
            $rows = $db->select('SELECT * FROM profile_links WHERE profile_id = :id', ['id' => $profile]);

            Assert::same(2, count($rows));

            foreach ($rows as $row) {
                Assert::false(in_array($tokens['qr'], $row, true) || in_array($tokens['url'], $row, true));
            }
        });
    },
    '1 回使うと無効になる。もう 1 本はそのまま使える' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make): void {
            $profile = $make();
            $tokens = $links->issue($profile, 1_000_000);

            Assert::same($profile, $links->consume($tokens['qr'], 1_000_010));
            Assert::null($links->consume($tokens['qr'], 1_000_011), '2 回目');
            Assert::null($links->peek($tokens['qr'], 1_000_011));
            Assert::same($profile, $links->consume($tokens['url'], 1_000_012), 'コピー用は別の 1 回');
        });
    },
    '見ただけ（peek）では無効にならない' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make): void {
            $profile = $make();
            $tokens = $links->issue($profile, 1_000_000);

            $links->peek($tokens['qr'], 1_000_001);
            $links->peek($tokens['qr'], 1_000_002);
            Assert::same($profile, $links->consume($tokens['qr'], 1_000_003));
        });
    },
    '期限が切れると使えない（QR は 10 分、コピー用は 24 時間）' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make): void {
            $profile = $make();
            $tokens = $links->issue($profile, 1_000_000);

            Assert::same($profile, $links->peek($tokens['qr'], 1_000_000 + 599));
            Assert::null($links->peek($tokens['qr'], 1_000_000 + 600));
            Assert::null($links->consume($tokens['qr'], 1_000_000 + 600));
            Assert::same($profile, $links->peek($tokens['url'], 1_000_000 + 86399));
            Assert::null($links->consume($tokens['url'], 1_000_000 + 86400));
        });
    },
    '作り直すと、まだ使っていない前のリンクは無効になる' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make): void {
            $profile = $make();
            $old = $links->issue($profile, 1_000_000);
            $new = $links->issue($profile, 1_000_100);

            Assert::null($links->consume($old['qr'], 1_000_101));
            Assert::null($links->consume($old['url'], 1_000_101));
            Assert::same($profile, $links->consume($new['url'], 1_000_101));
        });
    },
    'ほかの入れ物のリンクには影響しない' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make): void {
            $mine = $make();
            $theirs = $make();
            $theirTokens = $links->issue($theirs, 1_000_000);
            $links->issue($mine, 1_000_050);

            Assert::same($theirs, $links->consume($theirTokens['qr'], 1_000_060));
        });
    },
    '間違った合い札は使えない' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links): void {
            Assert::null($links->peek(LinkToken::generate()));
            Assert::null($links->consume(LinkToken::generate()));
        });
    },
    '入れ物が消えると、リンクも一緒に消える' => static function () use ($withDb): void {
        $withDb(static function (ProfileLinkRepository $links, callable $make, Database $db): void {
            $profile = $make();
            $tokens = $links->issue($profile, 1_000_000);
            $db->execute('DELETE FROM profiles WHERE id = :id', ['id' => $profile]);

            Assert::null($links->consume($tokens['url'], 1_000_001));
        });
    },
];
