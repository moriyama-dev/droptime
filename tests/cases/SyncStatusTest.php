<?php

declare(strict_types=1);

use DropTime\Support\SyncStatus;
use DropTime\Tests\Assert;

/** 空の var/ を一時的に作る。 */
function syncVarDir(): string
{
    $dir = sys_get_temp_dir() . '/dt-sync-' . bin2hex(random_bytes(6));
    mkdir($dir . '/sync', 0775, true);
    mkdir($dir . '/logs', 0775, true);

    return $dir;
}

function syncCleanup(string $dir): void
{
    foreach (['/sync/last.sha256', '/sync/received.txt', '/logs/sync-prod.log'] as $file) {
        @unlink($dir . $file);
    }

    @rmdir($dir . '/sync');
    @rmdir($dir . '/logs');
    @rmdir($dir);
}

return [
    '同期の印が何も無ければ null' => static function (): void {
        $dir = syncVarDir();
        Assert::null(SyncStatus::read($dir));
        syncCleanup($dir);
    },
    '送る側: 最後に運べた時刻と、うまくいっていること' => static function (): void {
        $dir = syncVarDir();
        file_put_contents($dir . '/sync/last.sha256', "abc\n");
        touch($dir . '/sync/last.sha256', 1_800_000_000);
        file_put_contents($dir . '/logs/sync-prod.log', "2026-12-06 10:10:20 EST VM の大会データが変わったので本番へ運びます\n取り込みました。\n2026-12-06 10:10:27 EST 本番へ運びました\n");

        Assert::same(['role' => 'sender', 'at' => 1_800_000_000, 'ok' => true], SyncStatus::read($dir));
        syncCleanup($dir);
    },
    '送る側: 最後の合図が失敗なら、止まっていると分かる' => static function (): void {
        $dir = syncVarDir();
        file_put_contents($dir . '/sync/last.sha256', "abc\n");
        file_put_contents($dir . '/logs/sync-prod.log', "2026-12-06 10:10:27 EST 本番へ運びました\n2026-12-06 10:20:01 EST 失敗しました。次の回にやり直します\n");

        Assert::false(SyncStatus::read($dir)['ok']);

        // 次の回でうまくいけば、元に戻る。
        file_put_contents($dir . '/logs/sync-prod.log', "2026-12-06 10:30:02 EST 本番へ運びました\n", FILE_APPEND);
        Assert::true(SyncStatus::read($dir)['ok']);
        syncCleanup($dir);
    },
    '受ける側: 取り込みの終わりに書いた印の時刻を返す' => static function (): void {
        $dir = syncVarDir();
        rmdir($dir . '/sync');
        SyncStatus::markReceived($dir);

        $status = SyncStatus::read($dir);
        Assert::same('receiver', $status['role']);
        Assert::true($status['ok']);
        Assert::true(abs((int) $status['at'] - time()) < 5);
        syncCleanup($dir);
    },
];
