<?php

declare(strict_types=1);

namespace DropTime\Repository;

use DropTime\Db\Database;
use DropTime\Support\Clock;

/**
 * 保護者のお気に入りと、その入れ物（プロフィール）。
 *
 * プロフィールは合言葉とは別の軽い識別で、引き継ぎコードの SHA-256 だけを
 * 持つ。個人アカウントではないので、氏名やメールは持たない。
 */
final class FavoriteRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param bool $preview 管理者が「はじめての人」として試している間に作るもの（後で消す印を付ける） */
    public function createProfile(bool $preview = false): int
    {
        $now = Clock::utcNow();

        // key_hash は発行までの間、推測不能なダミーで埋めておく（UNIQUE のため）。
        return $this->db->insert(
            'INSERT INTO profiles (key_hash, created_at, last_seen_at, is_preview)'
            . ' VALUES (:key_hash, :created_at, :last_seen_at, :is_preview)',
            [
                'key_hash' => hash('sha256', 'unissued:' . bin2hex(random_bytes(32))),
                'created_at' => $now,
                'last_seen_at' => $now,
                'is_preview' => $preview ? 1 : 0,
            ]
        );
    }

    /**
     * 管理者が「はじめての人」として試した跡を消す。
     * 消すのは、試しの印（is_preview = 1）が付いた入れ物（お気に入り・端末・通知は外部キーで一緒に消える）と、
     * 試しの端末の目印の結び付けだけ。利用者の入れ物には印が無いので触れない。
     *
     * @return int 消した入れ物の数
     */
    public function deletePreviewProfiles(?string $previewDeviceHash): int
    {
        if ($previewDeviceHash !== null) {
            $this->db->execute('DELETE FROM profile_devices WHERE device_hash = :device_hash', ['device_hash' => $previewDeviceHash]);
        }

        return $this->db->execute('DELETE FROM profiles WHERE is_preview = 1');
    }

    public function profileExists(int $id): bool
    {
        return $this->db->selectValue('SELECT 1 FROM profiles WHERE id = :id', ['id' => $id]) !== null;
    }

    public function findProfileByKeyHash(string $keyHash): ?int
    {
        $id = $this->db->selectValue('SELECT id FROM profiles WHERE key_hash = :key_hash', ['key_hash' => $keyHash]);

        return $id === null ? null : (int) $id;
    }

    /** 引き継ぎコードを差し替える。古いコードはその時点で無効になる。 */
    public function setKeyHash(int $profileId, string $keyHash): void
    {
        $this->db->execute(
            'UPDATE profiles SET key_hash = :key_hash WHERE id = :id',
            ['key_hash' => $keyHash, 'id' => $profileId]
        );
    }

    public function touch(int $profileId): void
    {
        $this->db->execute(
            'UPDATE profiles SET last_seen_at = :now WHERE id = :id',
            ['now' => Clock::utcNow(), 'id' => $profileId]
        );
    }

    /** @return list<array<string, mixed>> */
    public function favoritesOf(int $profileId): array
    {
        return $this->db->select(
            'SELECT s.*, t.name AS team_name FROM favorites f'
            . ' JOIN swimmers s ON s.id = f.swimmer_id'
            . ' LEFT JOIN teams t ON t.id = s.team_id'
            . ' WHERE f.profile_id = :profile_id'
            . ' ORDER BY s.last_name, s.first_name',
            ['profile_id' => $profileId]
        );
    }

    /** @return list<int> */
    public function favoriteIdsOf(int $profileId): array
    {
        $rows = $this->db->select(
            'SELECT swimmer_id FROM favorites WHERE profile_id = :profile_id',
            ['profile_id' => $profileId]
        );

        return array_map(static fn (array $row): int => (int) $row['swimmer_id'], $rows);
    }

    /** 端末の Cookie（の SHA-256）が指す入れ物。 */
    public function profileForDevice(string $deviceHash): ?int
    {
        $id = $this->db->selectValue(
            'SELECT profile_id FROM profile_devices WHERE device_hash = :device_hash',
            ['device_hash' => $deviceHash]
        );

        return $id === null ? null : (int) $id;
    }

    /** 端末を入れ物に結び付ける。結び付け済みなら、指す先と最終アクセスを更新する。 */
    public function linkDevice(string $deviceHash, int $profileId): void
    {
        $now = Clock::utcNow();

        $this->db->execute(
            'INSERT INTO profile_devices (device_hash, profile_id, created_at, last_seen_at)'
            . ' VALUES (:device_hash, :profile_id, :created_at, :last_seen_at)'
            . ' ON DUPLICATE KEY UPDATE profile_id = VALUES(profile_id), last_seen_at = VALUES(last_seen_at)',
            ['device_hash' => $deviceHash, 'profile_id' => $profileId, 'created_at' => $now, 'last_seen_at' => $now]
        );
    }

    /**
     * 「この端末のお気に入りを消す」。端末の結び付けを外し、ほかに結び付いた端末が
     * 無ければ入れ物ごと（お気に入りも）消す。引き継ぎコードで繋いだ別の端末があれば、
     * そちらのお気に入りは残す。
     */
    public function forgetDevice(int $profileId, ?string $deviceHash): void
    {
        if ($deviceHash !== null) {
            $this->db->execute('DELETE FROM profile_devices WHERE device_hash = :device_hash', ['device_hash' => $deviceHash]);
        }

        $others = $this->db->selectValue(
            'SELECT COUNT(*) FROM profile_devices WHERE profile_id = :profile_id',
            ['profile_id' => $profileId]
        );

        if ((int) $others === 0) {
            $this->db->execute('DELETE FROM profiles WHERE id = :id', ['id' => $profileId]);
        }
    }

    /** お気に入りの上限（config の favorites.max）。設定が無ければ 5 人。 */
    public const DEFAULT_MAX = 5;

    public function add(int $profileId, int $swimmerId): void
    {
        $this->db->execute(
            'INSERT IGNORE INTO favorites (profile_id, swimmer_id, created_at) VALUES (:profile_id, :swimmer_id, :created_at)',
            ['profile_id' => $profileId, 'swimmer_id' => $swimmerId, 'created_at' => Clock::utcNow()]
        );
    }

    public function remove(int $profileId, int $swimmerId): void
    {
        $this->db->execute(
            'DELETE FROM favorites WHERE profile_id = :profile_id AND swimmer_id = :swimmer_id',
            ['profile_id' => $profileId, 'swimmer_id' => $swimmerId]
        );
    }

    /**
     * お気に入り選手の「これから泳ぐ」エントリー。
     * 終わっていない大会（終了日または開始日が今日以降）のものだけを返す。
     *
     * @return list<array<string, mixed>>
     */
    public function upcomingEntries(int $profileId, string $todayIso): array
    {
        return $this->db->select(
            'SELECT en.heat, en.lane, en.heat_starts_at, en.seed_time_cs, en.seed_is_ntime,'
            . ' s.id AS swimmer_id, s.full_name AS swimmer_name,'
            . ' e.id AS event_id, e.event_number, e.round, e.gender, e.age_group, e.distance, e.stroke,'
            . ' e.course, e.is_relay, e.sort_order, e.scheduled_time,'
            . ' m.id AS meet_id, m.name AS meet_name, m.start_date, m.end_date, m.venue'
            . ' FROM favorites f'
            . ' JOIN entries en ON en.swimmer_id = f.swimmer_id'
            . ' JOIN swimmers s ON s.id = f.swimmer_id'
            . ' JOIN events e ON e.id = en.event_id'
            . ' JOIN meets m ON m.id = e.meet_id'
            . ' WHERE f.profile_id = :profile_id'
            . ' AND COALESCE(m.end_date, m.start_date) >= :today'
            . ' ORDER BY m.start_date, e.sort_order, en.heat, en.lane',
            ['profile_id' => $profileId, 'today' => $todayIso]
        );
    }

    /**
     * 泳ぎ終わった種目の結果。正式な結果（results）を先に、まだ無いものは大会当日に本番が
     * 速報サイトから読んだ結果（live_results）で補う。スケジュールの「泳ぎ終わりました」のカードに出す。
     *
     * @param list<array{swimmer_id: int, event_id: int}> $pairs
     * @return array<string, array{final_time_cs: ?int, place: ?int, status: string}> 'swimmer_id|event_id' => 結果
     */
    public function resultsFor(array $pairs): array
    {
        if ($pairs === []) {
            return [];
        }

        $where = implode(' OR ', array_fill(0, count($pairs), '(x.swimmer_id = ? AND x.event_id = ?)'));
        $params = [];

        foreach ($pairs as $pair) {
            $params[] = (int) $pair['swimmer_id'];
            $params[] = (int) $pair['event_id'];
        }

        $official = $this->db->select(
            'SELECT x.swimmer_id, x.event_id, x.final_time_cs, x.place, x.status FROM results x WHERE ' . $where,
            $params
        );
        $live = $this->db->select(
            'SELECT x.swimmer_id, x.event_id, x.final_time_cs, x.place, x.status FROM ('
            . 'SELECT lr.swimmer_id, e.id AS event_id, lr.final_time_cs, lr.place, lr.status'
            . ' FROM live_results lr'
            . ' JOIN events e ON e.meet_id = lr.meet_id AND e.event_number = lr.event_number AND e.round = lr.round'
            . ') x WHERE ' . $where,
            $params
        );

        $found = [];

        // 速報を先に入れ、正式な結果で上書きする。
        foreach ([...$live, ...$official] as $row) {
            $found[(int) $row['swimmer_id'] . '|' . (int) $row['event_id']] = [
                'final_time_cs' => $row['final_time_cs'] === null ? null : (int) $row['final_time_cs'],
                'place' => $row['place'] === null ? null : (int) $row['place'],
                'status' => (string) $row['status'],
            ];
        }

        return $found;
    }

    /**
     * お気に入り選手の最近の結果。ホームの下段に出す。
     *
     * @return list<array<string, mixed>>
     */
    public function recentResults(int $profileId, int $limit = 10): array
    {
        return $this->db->select(
            'SELECT r.final_time_cs, r.place, r.status,'
            . ' s.id AS swimmer_id, s.full_name AS swimmer_name,'
            . ' e.id AS event_id, e.event_number, e.round, e.gender, e.age_group, e.distance, e.stroke, e.course, e.is_relay,'
            . ' m.id AS meet_id, m.name AS meet_name, m.start_date'
            . ' FROM favorites f'
            . ' JOIN results r ON r.swimmer_id = f.swimmer_id'
            . ' JOIN swimmers s ON s.id = f.swimmer_id'
            . ' JOIN events e ON e.id = r.event_id'
            . ' JOIN meets m ON m.id = e.meet_id'
            . ' WHERE f.profile_id = :profile_id'
            . ' ORDER BY m.start_date DESC, e.sort_order DESC'
            . ' LIMIT ' . max(1, $limit),
            ['profile_id' => $profileId]
        );
    }
}
