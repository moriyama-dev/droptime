<?php

declare(strict_types=1);

namespace DropTime\Import;

use DropTime\Support\Config;

/**
 * 2 段組みの PDF（Hy-Tek MEET MANAGER の Meet Program＝組分け表）をテキストに起こす。
 *
 * そのまま pdftotext -layout にかけると、左右の段の行が 1 行に混ざって読めない。
 * そこで 1 ページずつ、
 *   1. 上端の見出しの帯（全幅: 主催・大会名・「Meet Program - <曜日> <日付>」）
 *   2. 本文の左の段
 *   3. 本文の右の段
 * の順に切り出して並べる。ページの区切りには改ページ（\f）を置く。
 *
 * 見出しの帯の高さと段の境目は、実物（2026 年 12 月の大会の組分け表・レター判）で
 * 測った値: 見出しは上端から約 67pt まで、本文は約 80pt から、段の境目はページの中央。
 * 外部コマンドの引数は必ず escapeshellarg() を通す。
 */
final class PdfColumnText
{
    /** 見出しの帯の下端（pt）。見出しの 3 行目の下端が約 66.5pt、本文の 1 行目の上端が約 79.9pt。 */
    public const HEADER_BOTTOM = 72;

    public function __construct(
        private readonly string $pdftotext,
        private readonly string $pdfinfo,
    ) {
    }

    public static function fromConfig(): self
    {
        $config = Config::instance();

        return new self(
            $config->string('tools.pdftotext', '/usr/bin/pdftotext'),
            $config->string('tools.pdfinfo', '/usr/bin/pdfinfo'),
        );
    }

    /**
     * @return string ページごとに「見出し → 左の段 → 右の段」の順に並べたテキスト
     */
    public function extract(string $pdfPath): string
    {
        foreach ([$this->pdftotext, $this->pdfinfo] as $binary) {
            if (!is_file($binary) || !is_executable($binary)) {
                throw new ImportException('PDF を読む道具が見つかりません: ' . $binary);
            }
        }

        if (!is_file($pdfPath)) {
            throw new ImportException('PDF ファイルが見つかりません。');
        }

        $info = (string) shell_exec(escapeshellarg($this->pdfinfo) . ' ' . escapeshellarg($pdfPath) . ' 2>/dev/null');

        if (preg_match('/^Pages:\s+(\d+)/m', $info, $pages) !== 1
            || preg_match('/^Page size:\s+([\d.]+)\s+x\s+([\d.]+)/m', $info, $size) !== 1) {
            throw new ImportException('PDF のページ数と大きさを読めませんでした。');
        }

        $count = (int) $pages[1];
        $width = (int) floor((float) $size[1]);
        $height = (int) ceil((float) $size[2]);
        $half = intdiv($width, 2);
        $body = $height - self::HEADER_BOTTOM;
        $text = '';

        for ($page = 1; $page <= $count; $page++) {
            $text .= $this->crop($pdfPath, $page, 0, 0, $width, self::HEADER_BOTTOM);
            $text .= $this->crop($pdfPath, $page, 0, self::HEADER_BOTTOM, $half, $body);
            $text .= $this->crop($pdfPath, $page, $half, self::HEADER_BOTTOM, $width - $half, $body);
            $text .= "\f";
        }

        if (trim(str_replace("\f", '', $text)) === '') {
            throw new ImportException('PDF からテキストを取り出せませんでした（画像だけの PDF の可能性があります）。');
        }

        return $text;
    }

    private function crop(string $pdfPath, int $page, int $x, int $y, int $w, int $h): string
    {
        $command = sprintf(
            '%s -layout -enc UTF-8 -f %d -l %d -x %d -y %d -W %d -H %d %s - 2>/dev/null',
            escapeshellarg($this->pdftotext),
            $page,
            $page,
            $x,
            $y,
            $w,
            $h,
            escapeshellarg($pdfPath)
        );

        $out = shell_exec($command);

        // pdftotext は各ページの終わりに \f を付ける。区切りはこちらで置くので落とす。
        return is_string($out) ? rtrim(str_replace("\f", '', $out), "\n") . "\n" : '';
    }
}
