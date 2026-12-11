<?php

declare(strict_types=1);

namespace DropTime\Fetch;

/**
 * 速報の置き場を読む道具。普段は PortalClient（HTTP）、ブラウザでしか開けない置き場は BrowserClient（ヘッドレス Chrome）。
 */
interface PageClient
{
    public function baseUrl(): string;

    public function folderUrl(string $folder): string;

    public function requests(): int;

    /** @return array{status: int, body: string, last_modified: ?string} */
    public function get(string $url): array;

    /** 更新日時だけ（大会中に変わったかの目印）。 */
    public function lastModified(string $url): ?string;
}
