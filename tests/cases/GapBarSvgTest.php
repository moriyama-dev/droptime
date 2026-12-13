<?php

declare(strict_types=1);

use DropTime\Chart\GapBarSvg;
use DropTime\Tests\Assert;

/** @return array{x: float, width: float}|null 棒の位置と長さ */
function gapFill(string $svg): ?array
{
    if (preg_match('/class="gap-bar__fill" x="([\d.]+)" y="3" width="([\d.]+)"/', $svg, $m) !== 1) {
        return null;
    }

    return ['x' => (float) $m[1], 'width' => (float) $m[2]];
}

return [
    '速くなれば、真ん中から右へ金色の棒' => static function (): void {
        $svg = GapBarSvg::render(13, 1.0);
        $fill = gapFill($svg);

        Assert::true(str_contains($svg, 'gap-bar--faster'));
        Assert::same(150.0, $fill['x'], '真ん中（前回）から始まる');
        Assert::same(148.0, $fill['width'], '物差しいっぱい');
        Assert::false(str_contains($svg, '<text'), '文字は HTML 側に置く（横に伸ばすと歪む）');
    },
    '遅くなれば、真ん中から左へ' => static function (): void {
        $svg = GapBarSvg::render(-38, 0.5);
        $fill = gapFill($svg);

        Assert::true(str_contains($svg, 'gap-bar--slower'));
        Assert::same(150.0, $fill['x'] + $fill['width'], '右端が真ん中');
        Assert::same(74.0, $fill['width']);
    },
    'ごく小さな変化でも、見える長さは残す' => static function (): void {
        $fill = gapFill(GapBarSvg::render(1, 0.0001));

        Assert::true($fill['width'] >= 5.0, '最低の長さ');
    },
    '同じタイムなら棒は描かず、真ん中の線だけ' => static function (): void {
        $svg = GapBarSvg::render(0, 0.0);

        Assert::null(gapFill($svg));
        Assert::true(str_contains($svg, 'gap-bar__axis'));
    },
];
