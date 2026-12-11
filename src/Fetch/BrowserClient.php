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
    /** @var array{url: string, at: float, page: array{status: int, body: string, last_modified: ?string}}|null */
    private ?array $recent = null;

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
        // ブラウザでは更新日時だけを取れないので、lastModified も本文ごと読む。続けて同じページを読むときは
        // 読み直さない（大会中の見張り（LiveProgress）が更新日時 → 本文の順に読むため。相手の負担を増やさない）。
        if ($this->recent !== null && $this->recent['url'] === $url && microtime(true) - $this->recent['at'] < 60) {
            return $this->recent['page'];
        }

        $wait = $this->lastRequestAt + $this->delayMs / 1000 - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }

        $page = $this->browser->readPage($url);
        $this->lastRequestAt = microtime(true);
        $this->requests++;
        $this->recent = ['url' => $url, 'at' => $this->lastRequestAt, 'page' => $page];

        return $page;
    }

    public function lastModified(string $url): ?string
    {
        return $this->get($url)['last_modified'];
    }
}
