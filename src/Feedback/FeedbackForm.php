<?php

declare(strict_types=1);

namespace DropTime\Feedback;

/**
 * 設定の「ご意見を送る」の入力を確かめて、保存できる形にする。
 * 名前・連絡先は受け取らない。端末は iPhone／Android／PC の区別だけを残す。
 */
final class FeedbackForm
{
    /** 気持ち。1 がとても不満、5 がとても満足。 */
    public const MOODS = [1 => '😞', 2 => '🙁', 3 => '😐', 4 => '🙂', 5 => '😍'];

    /** 種類（任意）。 */
    public const CATEGORIES = ['hard', 'feature', 'data', 'other'];

    /** どの画面のことか（任意）。下のタブと同じ並び。 */
    public const SCREENS = ['schedule', 'scores', 'history', 'favorites', 'settings', 'other'];

    public const MAX_MESSAGE = 2000;

    /** 同じ端末（ログインのセッション）から 1 時間に送れる数。 */
    public const PER_HOUR = 5;

    /**
     * @param array<string, mixed> $post
     * @return array{mood: int, category: ?string, screen: ?string, message: ?string}|null 気持ちが選ばれていなければ null
     */
    public static function parse(array $post): ?array
    {
        $mood = is_scalar($post['mood'] ?? null) ? (int) $post['mood'] : 0;

        if (!isset(self::MOODS[$mood])) {
            return null;
        }

        $pick = static function (mixed $value, array $allowed): ?string {
            return is_string($value) && in_array($value, $allowed, true) ? $value : null;
        };

        $message = is_string($post['message'] ?? null) ? $post['message'] : '';
        // 制御文字を除き（改行とタブは残す）、前後の空白を落とし、長さを切る。
        $message = (string) preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $message));
        $message = trim(mb_substr($message, 0, self::MAX_MESSAGE));

        return [
            'mood' => $mood,
            'category' => $pick($post['category'] ?? null, self::CATEGORIES),
            'screen' => $pick($post['screen'] ?? null, self::SCREENS),
            'message' => $message === '' ? null : $message,
        ];
    }

    /** User-Agent から端末の大まかな種類だけを取る。 */
    public static function device(string $userAgent): string
    {
        if (preg_match('/iPhone|iPad|iPod/i', $userAgent) === 1) {
            return 'ios';
        }

        if (stripos($userAgent, 'Android') !== false) {
            return 'android';
        }

        return 'pc';
    }

    /**
     * 1 時間の上限に達していないか。$times は送った時刻（UNIX 秒）の並び。
     *
     * @param list<int> $times
     * @return list<int> 1 時間以内のものだけ
     */
    public static function recent(array $times, int $now): array
    {
        return array_values(array_filter($times, static fn (int $t): bool => $t > $now - 3600 && $t <= $now));
    }
}
