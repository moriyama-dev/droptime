<?php

declare(strict_types=1);

namespace DropTime\Feedback;

use DropTime\Db\Database;
use DropTime\Support\Clock;

/** 使い勝手のフィードバックの保存と、管理画面での読み出し。消す操作は置かない（利用者のデータ）。 */
final class FeedbackRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array{mood: int, category: ?string, screen: ?string, message: ?string} $form */
    public function add(array $form, string $lang, string $device, string $appVersion): void
    {
        $this->db->execute(
            'INSERT INTO feedback (mood, category, screen, message, lang, device, app_version, created_at)'
            . ' VALUES (:mood, :category, :screen, :message, :lang, :device, :version, :now)',
            [
                'mood' => $form['mood'],
                'category' => $form['category'],
                'screen' => $form['screen'],
                'message' => $form['message'],
                'lang' => substr($lang, 0, 8),
                'device' => $device,
                'version' => substr($appVersion, 0, 64),
                'now' => Clock::utcNow(),
            ]
        );
    }

    /** @return list<array<string, mixed>> 新しい順 */
    public function latest(int $limit = 200): array
    {
        return $this->db->select('SELECT * FROM feedback ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    public function unreadCount(): int
    {
        return (int) $this->db->selectValue('SELECT COUNT(*) FROM feedback WHERE read_at IS NULL');
    }

    public function markAllRead(): void
    {
        $this->db->execute('UPDATE feedback SET read_at = :now WHERE read_at IS NULL', ['now' => Clock::utcNow()]);
    }

    public function setDone(int $id, bool $done): void
    {
        $this->db->execute(
            'UPDATE feedback SET done_at = :at WHERE id = :id',
            ['at' => $done ? Clock::utcNow() : null, 'id' => $id]
        );
    }

    /** @return list<array<string, mixed>> まだ携帯へ知らせていないもの（古い順） */
    public function unnotified(): array
    {
        return $this->db->select('SELECT id, mood, category, message FROM feedback WHERE notified_at IS NULL ORDER BY id');
    }

    /** @param list<int> $ids */
    public function markNotified(array $ids): void
    {
        foreach ($ids as $id) {
            $this->db->execute('UPDATE feedback SET notified_at = :now WHERE id = :id', ['now' => Clock::utcNow(), 'id' => $id]);
        }
    }

    /** 全体で直近 1 時間に届いた数（いたずらの連投で表を埋めさせないため）。 */
    public function countLastHour(): int
    {
        return (int) $this->db->selectValue(
            'SELECT COUNT(*) FROM feedback WHERE created_at > :since',
            ['since' => gmdate('Y-m-d H:i:s', Clock::timestamp() - 3600)]
        );
    }
}
