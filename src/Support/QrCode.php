<?php

declare(strict_types=1);

namespace DropTime\Support;

use InvalidArgumentException;

/**
 * QR コードを自前で作る（引き継ぎリンクを別の端末のカメラで読むため）。
 *
 * 外部のサービスにもライブラリにも頼らない。リンクは合言葉の代わりになるので、外へ送らない。
 * 対応するのは、8 ビットのバイト列・誤り訂正レベル M・型番 1〜6（最大 106 バイト）だけ。
 * リンクは 60 バイトほどなので足りる。型番 7 以上で要る「型番の情報」は持たない。
 *
 * 規格は ISO/IEC 18004。座標は (y, x) = (行, 列)。
 */
final class QrCode
{
    /** 型番ごとの、誤り訂正の語数（1 ブロックあたり）と、各ブロックのデータの語数。レベル M。 */
    private const VERSIONS = [
        1 => ['ec' => 10, 'blocks' => [16]],
        2 => ['ec' => 16, 'blocks' => [28]],
        3 => ['ec' => 26, 'blocks' => [44]],
        4 => ['ec' => 18, 'blocks' => [32, 32]],
        5 => ['ec' => 24, 'blocks' => [43, 43]],
        6 => ['ec' => 16, 'blocks' => [27, 27, 27, 27]],
    ];

    /** 位置合わせパターンの中心（型番 2〜6 は 1 つだけ。行も列も同じ値）。 */
    private const ALIGNMENT = [2 => 18, 3 => 22, 4 => 26, 5 => 30, 6 => 34];

    /** 入れられる最大のバイト数（型番 6）。 */
    public const MAX_BYTES = 106;

    /**
     * 文字列を QR コードの升目にする。true が暗い升。
     *
     * @param int|null $forceMask 見張りのテスト用。ふだんは null（いちばん読みやすい模様を選ぶ）
     * @return list<list<bool>>
     */
    public static function matrix(string $text, ?int $forceMask = null): array
    {
        $length = strlen($text);

        if ($length === 0 || $length > self::MAX_BYTES) {
            throw new InvalidArgumentException('QR コードに入れられる長さではありません。');
        }

        $version = self::versionFor($length);
        $codewords = self::interleave($version, self::dataCodewords($text, $version));
        $size = 17 + 4 * $version;

        [$modules, $reserved] = self::functionPatterns($version, $size);
        self::placeData($modules, $reserved, $size, $codewords);

        $best = null;
        $bestPenalty = PHP_INT_MAX;

        foreach ($forceMask !== null ? [$forceMask] : range(0, 7) as $mask) {
            $candidate = self::applyMask($modules, $reserved, $size, $mask);
            self::placeFormat($candidate, $size, $mask);
            $penalty = self::penalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $candidate;
            }
        }

        /** @var list<list<bool>> $best */
        return $best;
    }

    /**
     * 画面にそのまま置ける SVG。背景は必ず白（暗い配色の画面でも読めるように）。
     * まわりに 4 升の余白を付ける（規格が求める静かな帯）。
     */
    public static function svg(string $text, string $title = ''): string
    {
        $matrix = self::matrix($text);
        $size = count($matrix);
        $quiet = 4;
        $full = $size + $quiet * 2;
        $path = '';

        foreach ($matrix as $y => $row) {
            $x = 0;

            while ($x < $size) {
                if (!$row[$x]) {
                    $x++;

                    continue;
                }

                $start = $x;

                while ($x < $size && $row[$x]) {
                    $x++;
                }

                $path .= 'M' . ($start + $quiet) . ' ' . ($y + $quiet) . 'h' . ($x - $start) . 'v1h-' . ($x - $start) . 'z';
            }
        }

        $label = $title === '' ? '' : '<title>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>';

        return '<svg class="qr" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $full . ' ' . $full . '"'
            . ' role="img" shape-rendering="crispEdges">' . $label
            . '<rect width="' . $full . '" height="' . $full . '" fill="#fff"/>'
            . '<path fill="#000" d="' . $path . '"/></svg>';
    }

    private static function versionFor(int $bytes): int
    {
        foreach (self::VERSIONS as $version => $spec) {
            // 先頭の 12 ビット（種類 4 ＋ 長さ 8）を引いた残りがデータ。
            if ($bytes * 8 + 12 <= array_sum($spec['blocks']) * 8) {
                return $version;
            }
        }

        throw new InvalidArgumentException('QR コードに入れられる長さではありません。');
    }

    /**
     * データの語（8 ビットずつ）。種類・長さ・本文・終わりの印・埋め草の順。
     *
     * @return list<int>
     */
    private static function dataCodewords(string $text, int $version): array
    {
        $capacity = array_sum(self::VERSIONS[$version]['blocks']);
        $bits = '0100' . str_pad(decbin(strlen($text)), 8, '0', STR_PAD_LEFT);

        foreach (unpack('C*', $text) ?: [] as $byte) {
            $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);

        $words = [];

        foreach (str_split($bits, 8) as $chunk) {
            $words[] = (int) bindec($chunk);
        }

        for ($pad = 0; count($words) < $capacity; $pad++) {
            $words[] = $pad % 2 === 0 ? 0xEC : 0x11;
        }

        return $words;
    }

    /**
     * ブロックに分けて誤り訂正の語を付け、規格の順（各ブロックから 1 語ずつ）に並べる。
     *
     * @param list<int> $data
     * @return list<int>
     */
    private static function interleave(int $version, array $data): array
    {
        $spec = self::VERSIONS[$version];
        $blocks = [];
        $ecBlocks = [];
        $offset = 0;

        foreach ($spec['blocks'] as $count) {
            $block = array_slice($data, $offset, $count);
            $offset += $count;
            $blocks[] = $block;
            $ecBlocks[] = self::reedSolomon($block, $spec['ec']);
        }

        $out = [];
        $longest = max($spec['blocks']);

        for ($i = 0; $i < $longest; $i++) {
            foreach ($blocks as $block) {
                if (isset($block[$i])) {
                    $out[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $spec['ec']; $i++) {
            foreach ($ecBlocks as $block) {
                $out[] = $block[$i];
            }
        }

        return $out;
    }

    /**
     * リード・ソロモン符号の誤り訂正の語。体は GF(2^8)・原始多項式 0x11D。
     *
     * @param list<int> $data
     * @return list<int>
     */
    private static function reedSolomon(array $data, int $degree): array
    {
        // 生成多項式 (x - α^0)(x - α^1)…(x - α^(degree-1)) の係数（最高次の 1 は持たない）。
        $generator = array_fill(0, $degree, 0);
        $generator[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $generator[$j] = self::multiply($generator[$j], $root);

                if ($j + 1 < $degree) {
                    $generator[$j] ^= $generator[$j + 1];
                }
            }

            $root = self::multiply($root, 2);
        }

        $remainder = array_fill(0, $degree, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;

            foreach ($generator as $j => $coefficient) {
                $remainder[$j] ^= self::multiply($coefficient, $factor);
            }
        }

        return $remainder;
    }

    /** GF(2^8) の掛け算。 */
    private static function multiply(int $a, int $b): int
    {
        $product = 0;

        for ($i = 7; $i >= 0; $i--) {
            $product = (($product << 1) ^ (($product >> 7) * 0x11D)) & 0xFF;

            if ((($b >> $i) & 1) === 1) {
                $product ^= $a;
            }
        }

        return $product;
    }

    /**
     * 決まった位置の模様（切り出し・タイミング・位置合わせ・形式の情報の場所）。
     *
     * @return array{0: list<list<bool>>, 1: list<list<bool>>} 升目と、データを置かない升の印
     */
    private static function functionPatterns(int $version, int $size): array
    {
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $set = static function (int $y, int $x, bool $dark) use (&$modules, &$reserved, $size): void {
            if ($y >= 0 && $y < $size && $x >= 0 && $x < $size) {
                $modules[$y][$x] = $dark;
                $reserved[$y][$x] = true;
            }
        };

        // タイミング（6 行目と 6 列目の点線）。
        for ($i = 0; $i < $size; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }

        // 切り出しの目印（3 つの角）と、そのまわりの白い帯。
        foreach ([[3, 3], [3, $size - 4], [$size - 4, 3]] as [$cy, $cx]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $distance = max(abs($dy), abs($dx));
                    $set($cy + $dy, $cx + $dx, $distance !== 2 && $distance !== 4);
                }
            }
        }

        // 位置合わせ（右下寄りの小さな目印）。
        if (isset(self::ALIGNMENT[$version])) {
            $center = self::ALIGNMENT[$version];

            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $set($center + $dy, $center + $dx, max(abs($dy), abs($dx)) !== 1);
                }
            }
        }

        // 形式の情報の場所を空けておく（中身は模様を決めてから入れる）。
        for ($i = 0; $i <= 8; $i++) {
            if (!$reserved[8][$i]) {
                $set(8, $i, false);
            }

            if (!$reserved[$i][8]) {
                $set($i, 8, false);
            }
        }

        for ($i = 0; $i < 8; $i++) {
            $set(8, $size - 1 - $i, false);
            $set($size - 1 - $i, 8, false);
        }

        // 必ず暗い升。
        $set($size - 8, 8, true);

        return [$modules, $reserved];
    }

    /**
     * データを右下から 2 列ずつ、上下に折り返しながら置く。
     *
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $reserved
     * @param list<int> $codewords
     */
    private static function placeData(array &$modules, array $reserved, int $size, array $codewords): void
    {
        $total = count($codewords) * 8;
        $index = 0;
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5; // タイミングの列は飛ばす
            }

            for ($step = 0; $step < $size; $step++) {
                $y = $upward ? $size - 1 - $step : $step;

                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;

                    if ($reserved[$y][$x]) {
                        continue;
                    }

                    // 語が尽きたあとの余りの升は明るいまま。
                    if ($index < $total) {
                        $modules[$y][$x] = (($codewords[$index >> 3] >> (7 - ($index & 7))) & 1) === 1;
                    }

                    $index++;
                }
            }

            $upward = !$upward;
        }
    }

    /**
     * データの升に模様をかける（決まった位置の模様には触らない）。
     *
     * @param list<list<bool>> $modules
     * @param list<list<bool>> $reserved
     * @return list<list<bool>>
     */
    private static function applyMask(array $modules, array $reserved, int $size, int $mask): array
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }

                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                    default => throw new InvalidArgumentException('模様の番号は 0〜7 です。'),
                };

                if ($invert) {
                    $modules[$y][$x] = !$modules[$y][$x];
                }
            }
        }

        return $modules;
    }

    /**
     * 形式の情報（誤り訂正レベルと模様の番号）を 2 か所に入れる。
     *
     * @param list<list<bool>> $modules
     */
    private static function placeFormat(array &$modules, int $size, int $mask): void
    {
        // レベル M は 00。上位 2 ビットがレベル、下位 3 ビットが模様。
        $data = $mask;
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }

        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

        // 左上のまわり。
        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = $bit($i);
        }

        $modules[7][8] = $bit(6);
        $modules[8][8] = $bit(7);
        $modules[8][7] = $bit(8);

        for ($i = 9; $i < 15; $i++) {
            $modules[8][14 - $i] = $bit($i);
        }

        // 右上と左下。
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 1 - $i] = $bit($i);
        }

        for ($i = 8; $i < 15; $i++) {
            $modules[$size - 15 + $i][8] = $bit($i);
        }

        $modules[$size - 8][8] = true;
    }

    /**
     * 読みにくさの点数（小さいほど読みやすい）。規格の 4 つの見方。
     *
     * @param list<list<bool>> $modules
     */
    private static function penalty(array $modules, int $size): int
    {
        $penalty = 0;
        $dark = 0;
        $lines = [];

        for ($y = 0; $y < $size; $y++) {
            $row = '';
            $column = '';

            for ($x = 0; $x < $size; $x++) {
                $row .= $modules[$y][$x] ? '1' : '0';
                $column .= $modules[$x][$y] ? '1' : '0';
            }

            $dark += substr_count($row, '1');
            $lines[] = $row;
            $lines[] = $column;
        }

        foreach ($lines as $line) {
            // 同じ色が 5 つ以上続く。
            if (preg_match_all('/0{5,}|1{5,}/', $line, $runs) > 0) {
                foreach ($runs[0] as $run) {
                    $penalty += 3 + strlen($run) - 5;
                }
            }

            // 切り出しの目印に似た並び。
            $penalty += 40 * (self::countOverlapping($line, '10111010000') + self::countOverlapping($line, '00001011101'));
        }

        // 2×2 の同じ色のかたまり。
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $color = $modules[$y][$x];

                if ($color === $modules[$y][$x + 1] && $color === $modules[$y + 1][$x] && $color === $modules[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        // 暗い升の割合が半分から離れているほど読みにくい。
        $penalty += intdiv((int) abs($dark * 100 / ($size * $size) - 50), 5) * 10;

        return $penalty;
    }

    private static function countOverlapping(string $haystack, string $needle): int
    {
        $count = 0;
        $offset = 0;

        while (($found = strpos($haystack, $needle, $offset)) !== false) {
            $count++;
            $offset = $found + 1;
        }

        return $count;
    }
}
