<?php

declare(strict_types=1);

namespace DropTime\Feedback;

use DropTime\Support\Lang;

/**
 * 管理者の携帯へ送る「フィードバックが届きました」の文面。bin/push-notify.php から使う。
 * 言語は Lang::init() で先に決めておく。
 */
final class FeedbackAlert
{
    private const PREVIEW = 60;

    /**
     * @param list<array<string, mixed>> $pending まだ知らせていないもの（古い順）
     * @return array{title: string, body: string, url: string, tag: string}|null
     */
    public static function payload(array $pending, string $basePath): ?array
    {
        if ($pending === []) {
            return null;
        }

        $latest = $pending[count($pending) - 1];
        $mood = FeedbackForm::MOODS[(int) $latest['mood']] ?? '';
        $category = isset($latest['category']) && in_array($latest['category'], FeedbackForm::CATEGORIES, true)
            ? Lang::t('feedback.category_' . $latest['category'])
            : '';
        $summary = $category === '' ? $mood : $mood . '・' . $category;

        $message = trim((string) ($latest['message'] ?? ''));
        $message = (string) preg_replace('/\s+/u', ' ', $message);

        if (mb_strlen($message) > self::PREVIEW) {
            $message = mb_substr($message, 0, self::PREVIEW) . '…';
        }

        $title = count($pending) === 1
            ? Lang::t('feedback.alert_title_one', $summary)
            : Lang::t('feedback.alert_title_many', count($pending), $summary);

        return [
            'title' => $title,
            'body' => $message !== '' ? $message : Lang::t('feedback.alert_no_message'),
            'url' => $basePath . '/admin/feedback',
            'tag' => 'feedback',
        ];
    }
}
