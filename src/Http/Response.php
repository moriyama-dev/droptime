<?php

declare(strict_types=1);

namespace DropTime\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /**
     * 送り先（Location）の「#…」を外す。画面の位置を app.js が戻すとき、ブラウザが
     * 目印まで画面を動かさないようにする（Kernel が KEEP_SCROLL_FIELD を見て呼ぶ）。
     */
    public function withoutFragment(): self
    {
        if (isset($this->headers['Location'])) {
            $this->headers['Location'] = explode('#', $this->headers['Location'], 2)[0];
        }

        return $this;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }
}
