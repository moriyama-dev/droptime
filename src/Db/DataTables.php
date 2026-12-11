<?php

declare(strict_types=1);

namespace DropTime\Db;

/**
 * データベースの表の 2 つの区分。
 *
 * - 大会データ: 正は VM。同期（bin/sync-prod.sh → bin/transfer-data.php）で本番を丸ごと入れ替える。
 * - 利用者のデータ: 正は本番。ログインの記録・端末・家族ごとのお気に入り・通知の登録・ご意見など、
 *   使っている人が本番で作ったもの。コードの反映や同期で、消す・上書きすることはしない。
 *
 * どちらにも入っていない表（取り込みの記録・速報の一時データなど）は、本番と VM で別々に持つ。
 * tests/cases/DataTablesTest.php が、マイグレーションと同期がこの区分を守っているかを見張る。
 */
final class DataTables
{
    /** 同期で VM から本番へ入れ替える表。外部キーの親 → 子の順。 */
    public const MEET_DATA = [
        'teams', 'swimmers', 'meets', 'meet_sessions', 'events', 'entries', 'results', 'splits',
        'swimmer_merges', 'swimmer_merge_candidates',
    ];

    /**
     * 常時起動 VM で作り、同期のときに本番へ「足す」表（入れ替えない・消さない。同じ行だけ新しい値にする）。
     * 主催クラブの速報から測った種目の所要時間（bin/live-progress.php --host-live）。速報サイトの大会の分は
     * 本番が自分で測るので、運ぶのは速報サイト以外の大会の行だけ（bin/transfer-data.php）。
     */
    public const WORKER_ADDITIVE = ['event_timings'];

    /** 利用者のデータ。マイグレーションでも同期でも消さない。 */
    public const USER_DATA = [
        'auth_sessions', 'profiles', 'profile_devices', 'favorites', 'push_subscriptions',
        'feedback', 'profile_links',
    ];

    /**
     * 反映の前後で数を比べる表。利用者が自分で消さない限り減らないもの。
     * （ログインの記録 auth_sessions と引き継ぎリンク profile_links は期限切れで自然に減るので比べない）
     */
    public const MUST_NOT_SHRINK = ['profiles', 'profile_devices', 'favorites', 'push_subscriptions', 'feedback'];

    /** @return array<string, int> 表 => 行数 */
    public static function countUserData(Database $db): array
    {
        $counts = [];

        foreach (self::USER_DATA as $table) {
            $counts[$table] = (int) $db->selectValue("SELECT COUNT(*) FROM `{$table}`");
        }

        return $counts;
    }
}
