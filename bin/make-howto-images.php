<?php

declare(strict_types=1);

/**
 * 開発用: 設定の「ホーム画面に追加する」手順の画像（public/assets/howto）を、英語・広東語の iPhone の表示に作り替える。
 *
 *   php bin/make-howto-images.php
 *
 * 元は Yoshi の iPhone（日本語・iOS 26）のスクリーンショット（ios-step2.png・ios-step3.png）。
 * 日本語の文字を消し（上下の色から縦に塗り直すので、背景の色むらが残る）、
 * 同じ位置に各言語の iOS の表示の文字をヘッドレス Chrome で描いて、ios-stepN-<言語>.png に書き出す。
 * 手順 1（アドレス欄）は文字が無いので全言語で同じ画像を使う。
 *
 * 文字は Apple のサポート（en-CA・zh-HK）の手順書の言葉に合わせた（2026-12-05 に確認）。
 * 英語・広東語の iPhone は日本語のページで「英語に翻訳」を出さないので、手順 2 はその行を切り落とす。
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('APP_ROOT', dirname(__DIR__));

$dir = APP_ROOT . '/public/assets/howto';
$chrome = (getenv('HOME') ?: '/tmp') . '/.local/share/headless-chrome/chrome';

/*
 * 画像ごとの文字の行。box は日本語の文字の範囲（測った値）、text は言語ごとの表示。
 * crop は切り出す縦の範囲（null なら全体）。
 */
$images = [
    2 => [
        'crop' => [160, 450],
        'rows' => [
            ['box' => [194, 220, 282, 262], 'text' => ['en' => 'Share', 'yue' => '分享']],
            ['box' => [194, 345, 615, 387], 'text' => ['en' => 'Add Bookmark', 'yue' => '加入書籤']],
        ],
    ],
    3 => [
        'crop' => null,
        'rows' => [
            ['box' => [191, 57, 700, 102], 'text' => ['en' => 'Add Bookmark to…', 'yue' => '將書籤加至…']],
            ['box' => [191, 210, 564, 252], 'text' => ['en' => 'Add to Favorites', 'yue' => '加至喜好項目']],
            ['box' => [191, 361, 612, 402], 'text' => ['en' => 'Add to Quick Note', 'yue' => '加至快速備忘錄']],
            ['box' => [191, 511, 469, 555], 'text' => ['en' => 'Find on Page', 'yue' => '在頁面上尋找']],
            ['box' => [191, 663, 564, 706], 'text' => ['en' => 'Add to Home Screen', 'yue' => '加至主畫面']],
        ],
    ],
];

$languages = [
    'en' => ['lang' => 'en', 'font' => '"Noto Sans CJK JP", sans-serif'],
    'yue' => ['lang' => 'zh-HK', 'font' => '"Noto Sans CJK HK", "Noto Sans CJK TC", sans-serif'],
];

$tmp = sys_get_temp_dir() . '/droptime-howto-' . bin2hex(random_bytes(4));
mkdir($tmp);

foreach ($images as $step => $spec) {
    $source = imagecreatefrompng("{$dir}/ios-step{$step}.png");

    if ($source === false) {
        fwrite(STDERR, "読めません: ios-step{$step}.png\n");
        exit(1);
    }

    // 日本語の文字を消す。列ごとに、範囲のすぐ上とすぐ下の色のあいだを縦になめらかにつなぐ。
    $pad = 8;

    foreach ($spec['rows'] as $row) {
        [$x0, $y0, $x1, $y1] = $row['box'];
        $top = $y0 - $pad - 2;
        $bottom = $y1 + $pad + 2;

        for ($x = $x0 - $pad; $x <= $x1 + $pad; $x++) {
            $a = imagecolorat($source, $x, $top);
            $b = imagecolorat($source, $x, $bottom);

            for ($y = $top + 1; $y < $bottom; $y++) {
                $t = ($y - $top) / ($bottom - $top);
                $mix = static fn (int $shift): int => (int) round((($a >> $shift) & 255) * (1 - $t) + (($b >> $shift) & 255) * $t);
                imagesetpixel($source, $x, $y, ($mix(16) << 16) | ($mix(8) << 8) | $mix(0));
            }
        }
    }

    [$cropTop, $cropBottom] = $spec['crop'] ?? [0, imagesy($source)];
    $width = imagesx($source);
    $height = $cropBottom - $cropTop;
    $blank = imagecrop($source, ['x' => 0, 'y' => $cropTop, 'width' => $width, 'height' => $height]);
    imagepng($blank, "{$tmp}/blank{$step}.png");

    foreach ($languages as $code => $language) {
        $spans = '';

        foreach ($spec['rows'] as $row) {
            [$x0, $y0, , $y1] = $row['box'];
            $center = ($y0 + $y1) / 2 - $cropTop;
            $spans .= sprintf(
                '<span style="left:%dpx;top:%dpx">%s</span>',
                $x0 - 2,
                (int) round($center - 40),
                htmlspecialchars($row['text'][$code], ENT_QUOTES)
            );
        }

        $html = <<<HTML
<!doctype html>
<html lang="{$language['lang']}"><head><meta charset="utf-8"><style>
html,body{margin:0;padding:0;background:#000}
.box{position:relative;width:{$width}px;height:{$height}px;background:url(blank{$step}.png) no-repeat}
span{position:absolute;height:80px;line-height:80px;white-space:nowrap;color:#fff;font-family:{$language['font']};
font-size:46px;font-weight:400;letter-spacing:0.01em;-webkit-font-smoothing:antialiased}
</style></head><body><div class="box">{$spans}</div></body></html>
HTML;
        file_put_contents("{$tmp}/{$code}{$step}.html", $html);
        $out = "{$dir}/ios-step{$step}-{$code}.png";
        $cmd = sprintf(
            '%s --screenshot=%s --window-size=%d,%d --force-device-scale-factor=1 --default-background-color=00000000 %s 2>/dev/null',
            escapeshellarg($chrome),
            escapeshellarg($out),
            $width,
            $height,
            escapeshellarg("file://{$tmp}/{$code}{$step}.html")
        );
        exec($cmd, $output, $status);

        if ($status !== 0 || !is_file($out)) {
            fwrite(STDERR, "書き出せませんでした: {$out}\n");
            exit(1);
        }

        // Chrome の PNG は RGBA なので、元と同じ RGB にして小さくする。
        $shot = imagecreatefrompng($out);
        $rgb = imagecreatetruecolor($width, $height);
        imagecopy($rgb, $shot, 0, 0, 0, 0, $width, $height);
        imagepng($rgb, $out, 9);
        printf("%s  %dx%d\n", basename($out), $width, $height);
    }
}

array_map('unlink', glob("{$tmp}/*") ?: []);
rmdir($tmp);
