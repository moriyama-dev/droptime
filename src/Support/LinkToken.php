<?php

declare(strict_types=1);

namespace DropTime\Support;

/**
 * 引き継ぎリンクの合い札（別の端末で開くと、同じお気に入りで使い始められるリンクの中身）。
 *
 * リンクは「合言葉 ＋ 家族のお気に入り」と同じ重みを持つので、
 * - 推測できない長さにする（32 種の文字 × 26 桁 ＝ 130 ビット）
 * - 合い札そのものは保存せず、SHA-256 だけを profile_links に置く
 * - 1 回使うと無効、期限つき（QR コードは短く、コピーして送るリンクは長く）
 *
 * 文字は小文字と数字だけ（URL にそのまま入り、メールで折り返されても読み取りやすい）。
 */
final class LinkToken
{
    /** QR コード用（その場で別の端末のカメラで読む）。 */
    public const KIND_QR = 'qr';
    /** コピーして自分に送るリンク用。 */
    public const KIND_URL = 'url';

    /** 種類ごとの有効期限（秒）。 */
    public const LIFETIME = [
        self::KIND_QR => 10 * 60,
        self::KIND_URL => 24 * 3600,
    ];

    private const ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';
    private const LENGTH = 26;

    public static function generate(): string
    {
        $token = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $token .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $token;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isValid(string $token): bool
    {
        return preg_match('/^[' . self::ALPHABET . ']{' . self::LENGTH . '}$/', $token) === 1;
    }

    /**
     * 貼り付けられた文字から合い札を取り出す。リンク全体でも、合い札だけでもよい。
     * 前後の空白・大文字・メールが付けた括弧や改行は吸収する。見つからなければ null。
     */
    public static function extract(string $input): ?string
    {
        $text = strtolower(trim($input));

        if (preg_match('~/link/([0-9a-z]{' . self::LENGTH . '})(?![0-9a-z])~', $text, $match) === 1 && self::isValid($match[1])) {
            return $match[1];
        }

        return self::isValid($text) ? $text : null;
    }
}
