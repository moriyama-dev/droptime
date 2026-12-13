<?php

declare(strict_types=1);

namespace DropTime\Http;

/**
 * リダイレクトをまたいで 1 回だけ表示するメッセージ。セッションに置く。
 *
 * $where は、1 つの画面の中のどこに出すかの目印（設定の画面は「端末の引き継ぎ」と「ご意見」で出す場所が違う）。
 * 空なら画面の決まった場所に出す。
 */
final class Flash
{
    private const KEY = 'flash';

    public static function success(string $message, string $where = ''): void
    {
        $_SESSION[self::KEY] = ['type' => 'success', 'message' => $message, 'where' => $where];
    }

    public static function error(string $message, string $where = ''): void
    {
        $_SESSION[self::KEY] = ['type' => 'error', 'message' => $message, 'where' => $where];
    }

    /**
     * 取り出すと同時に消える。
     *
     * @return array{type: string, message: string, where: string}|null
     */
    public static function pull(): ?array
    {
        $flash = $_SESSION[self::KEY] ?? null;
        unset($_SESSION[self::KEY]);

        if (!is_array($flash) || !isset($flash['type'], $flash['message'])) {
            return null;
        }

        return ['type' => (string) $flash['type'], 'message' => (string) $flash['message'], 'where' => (string) ($flash['where'] ?? '')];
    }
}
