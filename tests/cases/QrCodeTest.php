<?php

declare(strict_types=1);

use DropTime\Support\QrCode;
use DropTime\Tests\Assert;

/*
 * 自前の QR コード（src/Support/QrCode.php）。引き継ぎリンクを別の端末のカメラで読むために使う。
 *
 * 2026-12-11 に、型番 1〜6（長さ 11〜103 バイト）と模様 0〜7 のすべてを、外部の読み取りソフトで
 * 読めることを確かめた。ここでは、そのときの升目から変わっていないことと、規格の既知の値を見張る。
 * 作り方を変えたら、もう一度実物を読み取って確かめてから、下の指紋を更新する。
 */

$rows = static function (string $text, ?int $mask = null): array {
    return array_map(
        static fn (array $row): string => implode('', array_map(static fn (bool $dark): string => $dark ? '1' : '0', $row)),
        QrCode::matrix($text, $mask)
    );
};

return [
    '読み取りを確かめたときの升目から変わっていない' => static function () use ($rows): void {
        $matrix = $rows('https://example-site.test/link/0123456789abcdefghjkmnpqrs');
        Assert::same('d9d62462a1de87236417af4bfd6edac9070bf6c53655f8afc5f876eda29608e0', hash('sha256', implode("\n", $matrix)));
    },
    '長さに合わせて大きさ（型番）が決まる' => static function () use ($rows): void {
        Assert::same(21, count($rows(str_repeat('a', 14))), '型番 1 は 14 バイトまで');
        Assert::same(25, count($rows(str_repeat('a', 15))));
        Assert::same(33, count($rows(str_repeat('a', 58))), '本番のリンク（58 バイト）は型番 4');
        Assert::same(41, count($rows(str_repeat('a', QrCode::MAX_BYTES))), '型番 6 は 106 バイトまで');
    },
    '入らない長さ・空は断る' => static function (): void {
        foreach (['', str_repeat('a', QrCode::MAX_BYTES + 1)] as $text) {
            try {
                QrCode::matrix($text);
                Assert::true(false, '例外が出るはず');
            } catch (InvalidArgumentException) {
                Assert::true(true);
            }
        }
    },
    '3 つの角に切り出しの目印がある' => static function () use ($rows): void {
        $matrix = $rows('https://example-site.test/link/0123456789abcdefghjkmnpqrs');
        $size = count($matrix);
        $finder = ['1111111', '1000001', '1011101', '1011101', '1011101', '1000001', '1111111'];

        foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$top, $left]) {
            foreach ($finder as $i => $line) {
                Assert::same($line, substr($matrix[$top + $i], $left, 7));
            }
        }
    },
    '形式の情報が規格の表と合う（誤り訂正レベル M・模様 0〜7）' => static function () use ($rows): void {
        $expected = [
            '101010000010010', '101000100100101', '101111001111100', '101101101001011',
            '100010111111001', '100000011001110', '100111110010111', '100101010100000',
        ];

        foreach ($expected as $mask => $bits) {
            $m = $rows('https://example-site.test/link/0123456789abcdefghjkmnpqrs', $mask);
            $size = count($m);
            // 左上のまわり（上位のビットから）。
            $first = $m[8][0] . $m[8][1] . $m[8][2] . $m[8][3] . $m[8][4] . $m[8][5] . $m[8][7] . $m[8][8]
                . $m[7][8] . $m[5][8] . $m[4][8] . $m[3][8] . $m[2][8] . $m[1][8] . $m[0][8];
            // 左下と右上（同じ内容がもう 1 組）。
            $second = '';

            for ($i = 14; $i >= 8; $i--) {
                $second .= $m[$size - 15 + $i][8];
            }

            for ($i = 7; $i >= 0; $i--) {
                $second .= $m[8][$size - 1 - $i];
            }

            Assert::same($bits, $first, '模様 ' . $mask);
            Assert::same($bits, $second, '模様 ' . $mask . '（2 組目）');
        }
    },
    '誤り訂正の語が規格の例と合う' => static function (): void {
        $method = new ReflectionMethod(QrCode::class, 'reedSolomon');
        $method->setAccessible(true);
        // 規格の解説でよく使われる例（データ 16 語・誤り訂正 10 語）。
        $data = [32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17];
        Assert::same([196, 35, 39, 119, 235, 215, 231, 226, 93, 23], $method->invoke(null, $data, 10));
    },
    'SVG は白地に黒で、まわりに 4 升の余白がある' => static function (): void {
        $svg = QrCode::svg('https://example-site.test/link/0123456789abcdefghjkmnpqrs', 'QR <test>');
        Assert::true(str_contains($svg, 'viewBox="0 0 41 41"'), '33 升 + 余白 4 升 × 2');
        Assert::true(str_contains($svg, '<rect width="41" height="41" fill="#fff"/>'));
        Assert::true(str_contains($svg, '<path fill="#000" d="M4 4h7v1h-7z'), '左上の目印は余白の内側から始まる');
        Assert::true(str_contains($svg, '<title>QR &lt;test&gt;</title>'), '説明は HTML として安全にする');
        Assert::false(str_contains($svg, 'style='), 'CSP に触れる書き方をしない');
    },
];
