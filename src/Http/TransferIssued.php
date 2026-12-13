<?php

declare(strict_types=1);

namespace DropTime\Http;

use DropTime\Support\Lang;
use DropTime\Support\LinkToken;
use DropTime\Support\QrCode;

/**
 * 作った直後の引き継ぎコード・引き継ぎリンクを、1 回だけ画面に出すための預かり所。
 *
 * 作る操作（FavoritesController の issueCode・issueLink）がセッションに置き、
 * 「設定」の「端末の引き継ぎ」（SettingsController）が 1 回だけ取り出して見せる。
 * コードも合い札も保存されない（DB にはハッシュだけ）ので、ここで見せた後は二度と出せない。
 */
final class TransferIssued
{
    /** 発行直後のコードを 1 回だけ表示するためのセッションキー。 */
    private const CODE_KEY = 'favorites.issued_code';
    /** 作った直後の引き継ぎリンク（QR コード用・コピー用の合い札）を 1 回だけ表示するためのセッションキー。 */
    private const LINK_KEY = 'favorites.issued_link';

    public static function rememberCode(string $prettyCode): void
    {
        $_SESSION[self::CODE_KEY] = $prettyCode;
    }

    /** @param array<string, string> $tokens ProfileLinkRepository::issue() の戻り値（種類 => 合い札） */
    public static function rememberLink(array $tokens): void
    {
        $_SESSION[self::LINK_KEY] = $tokens;
    }

    /**
     * 預かっているコードとリンクを取り出す（取り出したら消える）。
     * 出すものがあれば、開き直したときに出す「前回の画面」として取っておかない。
     *
     * @return array{code: ?string, link: array{qrSvg: ?string, url: string, qrMinutes: int, urlHours: int}|null}
     */
    public static function pull(Context $context, Request $request): array
    {
        $code = $_SESSION[self::CODE_KEY] ?? null;
        $link = self::link($context, $request, $_SESSION[self::LINK_KEY] ?? null);
        unset($_SESSION[self::CODE_KEY], $_SESSION[self::LINK_KEY]);

        $code = is_string($code) ? $code : null;

        if ($code !== null || $link !== null) {
            LaunchCache::skipThisResponse();
        }

        return ['code' => $code, 'link' => $link];
    }

    /**
     * 作った直後のリンクを、画面に出す形（QR コードの SVG と、コピー用のアドレス）にする。
     *
     * @return array{qrSvg: ?string, url: string, qrMinutes: int, urlHours: int}|null
     */
    private static function link(Context $context, Request $request, mixed $tokens): ?array
    {
        if (!is_array($tokens)
            || !is_string($tokens[LinkToken::KIND_QR] ?? null) || !LinkToken::isValid($tokens[LinkToken::KIND_QR])
            || !is_string($tokens[LinkToken::KIND_URL] ?? null) || !LinkToken::isValid($tokens[LinkToken::KIND_URL])) {
            return null;
        }

        try {
            $qrSvg = QrCode::svg(self::linkUrl($context, $request, $tokens[LinkToken::KIND_QR]), Lang::t('fav.link_qr_alt'));
        } catch (\InvalidArgumentException) {
            $qrSvg = null; // アドレスが長すぎて QR コードに入らない設置先。コピー用のリンクだけを出す。
        }

        return [
            'qrSvg' => $qrSvg,
            'url' => self::linkUrl($context, $request, $tokens[LinkToken::KIND_URL]),
            'qrMinutes' => intdiv(LinkToken::LIFETIME[LinkToken::KIND_QR], 60),
            'urlHours' => intdiv(LinkToken::LIFETIME[LinkToken::KIND_URL], 3600),
        ];
    }

    /**
     * 引き継ぎリンクの完全なアドレス。
     * 本番では設定（app.home_url）のホストを使う。Host ヘッダーは送る側が自由に書けるので使わない。
     */
    private static function linkUrl(Context $context, Request $request, string $token): string
    {
        $config = $context->config;
        $path = $config->string('app.base_path', '') . $context->router->url('link.show', ['token' => $token]);

        if ($config->isDev()) {
            return $request->devOrigin() . $path;
        }

        $home = parse_url($config->string('app.home_url', 'https://droptime.takumi.ca/'));
        $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? 'droptime.takumi.ca')
            . (isset($home['port']) ? ':' . $home['port'] : '');

        return $origin . $path;
    }
}
