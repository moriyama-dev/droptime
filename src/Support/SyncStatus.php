<?php

declare(strict_types=1);

namespace DropTime\Support;

/**
 * 大会データの同期（VM → 本番）が、最後にいつ・うまくいったか。管理画面のいちばん上に出す。
 *
 * 同期は VM の cron が bin/sync-prod.sh を 10 分ごとに動かし、データが変わっていれば本番へ運ぶ。
 * うまくいったかどうかは、今までログ（var/logs/sync-prod.log）を開かないと分からなかった。
 *
 *   送る側（VM）  : var/sync/last.sha256 の更新時刻が、最後に運べた時刻。
 *                   ログの最後の合図が「失敗しました」なら、いま止まっている。
 *   受ける側（本番）: bin/transfer-data.php が取り込みの終わりに var/sync/received.txt を書く。
 *
 * どちらの印も無ければ null（同期を使っていない環境）。
 */
final class SyncStatus
{
    /** ログの合図（bin/sync-prod.sh が書く文言と同じにする）。 */
    private const MARK_OK = '本番へ運びました';
    private const MARK_FAILED = '失敗しました';

    /**
     * @return array{role: 'sender'|'receiver', at: ?int, ok: bool}|null
     */
    public static function read(string $varDir): ?array
    {
        $sent = $varDir . '/sync/last.sha256';
        $log = $varDir . '/logs/sync-prod.log';
        $received = $varDir . '/sync/received.txt';

        if (is_file($sent) || is_file($log)) {
            return [
                'role' => 'sender',
                'at' => is_file($sent) ? (filemtime($sent) ?: null) : null,
                'ok' => !self::lastRunFailed($log),
            ];
        }

        if (is_file($received)) {
            return ['role' => 'receiver', 'at' => filemtime($received) ?: null, 'ok' => true];
        }

        return null;
    }

    /** 受ける側の印を書く（bin/transfer-data.php の取り込みが終わったとき）。 */
    public static function markReceived(string $varDir): void
    {
        $dir = $varDir . '/sync';

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        @file_put_contents($dir . '/received.txt', gmdate('c') . "\n");
    }

    /** ログの終わりのほうを読み、最後の合図が失敗かどうかを返す。 */
    private static function lastRunFailed(string $log): bool
    {
        if (!is_file($log)) {
            return false;
        }

        $size = (int) filesize($log);
        $handle = @fopen($log, 'rb');

        if ($handle === false) {
            return false;
        }

        // 取り込みの出力が合図の間に挟まるので、終わりから多めに読む。
        fseek($handle, max(0, $size - 65536));
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        $ok = strrpos($tail, self::MARK_OK);
        $failed = strrpos($tail, self::MARK_FAILED);

        return $failed !== false && ($ok === false || $failed > $ok);
    }
}
