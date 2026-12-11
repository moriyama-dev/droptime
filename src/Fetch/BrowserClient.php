<?php

declare(strict_types=1);

namespace DropTime\Fetch;

use DropTime\Evidence\HeadlessBrowser;

/**
 * ブラウザでしか開けない速報の置き場を、ヘッドレス Chrome で人がブラウザで見るのと同じように読む。
 *
 * 主催クラブが無料ホスティングに速報を置くと、最初に JavaScript でクッキーを作るページが返り、
 * HTTP だけでは本来のページに進めない（クッキーを持ち出しても通らない）。2026-12-11 Yoshi の許可のうえで、
 * そういう置き場だけ、Chrome でページを開いて中身を読む。読むのは公開されている速報だけ。
 * 相手に負担をかけないよう、1 ページごとに間を空ける（既定 1 秒）。
 */
final class BrowserClient implements PageClient
{
    private int $requests = 0;
    private float $lastRequestAt = 0.0;

    public function __construct(
        private readonly HeadlessBrowser $browser,
        private readonly string $baseUrl,
        private readonly int $delayMs = 1000,
    ) {
    }

    public function baseUrl(): string
    {
        return rtrim($this->baseUrl, '/') . '/';
    }

    public function folderUrl(string $folder): string
    {
        return $this->baseUrl() . $folder . '/';
    }

    public function requests(): int
    {
        return $this->requests;
    }

    public function get(string $url): array
    {
        $wait = $this->lastRequestAt + $this->delayMs / 1000 - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        $page = $this->browser->readPage($url);
        $this->lastRequestAt = microtime(true);
        $this->requests++;

        return $page;
    }

    public function lastModified(string $url): ?string
    {
        return $this->get($url)['last_modified'];
    }
}
