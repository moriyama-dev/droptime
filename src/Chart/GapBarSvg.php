<?php

declare(strict_types=1);

namespace DropTime\Chart;

/**
 * 前回との変化を、真ん中から左右へ伸びる 1 本の棒で見せる（成績タブ ① のカード）。
 *
 * 真ん中の縦線が「前回のタイム」。速くなれば右へ金色の棒、遅くなれば左へ灰色の棒が伸びる。
 * 長さは LatestComparison の gap_scale（この大会でいちばん大きく変わった種目を 1 にした割合）。
 * 距離の違う種目を並べても、どれがどのくらい変わったかを長さで比べられる。
 *
 * 以前は「タイムに比例した 2 本の棒」で比べていたが、1〜2 秒の差が数 px にしかならなかった。
 * この棒は差そのものだけを描くので、小さな変化も目に見える長さになる。
 *
 * BarSvg と同じく、CSP がインラインの style を許さないので長さは rect の属性で持たせ、
 * 文字は SVG に入れず HTML 側に置く（横に伸ばすので SVG 内の文字は歪む）。
 * 伸びる動きは CSS に任せる（.gap-bar__fill を真ん中を起点に scaleX(0) → 1）。
 */
final class GapBarSvg
{
    private const WIDTH = 300;
    private const HEIGHT = 18;
    private const MID = 150;

    /** 変化があるのに棒が見えないほど短くならないようにする、最低の長さ（片側の割合）。 */
    private const MIN_FILL = 0.04;

    /**
     * @param int   $gapCs 前回より速くなった 1/100 秒（遅くなれば負、同じなら 0）
     * @param float $scale 棒の長さ（片側に対する 0〜1）
     */
    public static function render(int $gapCs, float $scale): string
    {
        $half = self::MID;
        $length = $gapCs === 0 ? 0.0 : max(self::MIN_FILL, min(1.0, $scale)) * ($half - 2);
        $variant = $gapCs > 0 ? 'faster' : ($gapCs < 0 ? 'slower' : 'same');

        $svg = sprintf(
            '<svg class="gap-bar gap-bar--%s" viewBox="0 0 %d %d" preserveAspectRatio="none" aria-hidden="true" focusable="false">',
            $variant,
            self::WIDTH,
            self::HEIGHT
        );
        $svg .= sprintf('<rect class="gap-bar__track" x="0" y="3" width="%d" height="%d" rx="6"/>', self::WIDTH, self::HEIGHT - 6);

        if ($length > 0) {
            $x = $gapCs > 0 ? self::MID : self::MID - $length;
            $svg .= sprintf(
                '<rect class="gap-bar__fill" x="%.1f" y="3" width="%.1f" height="%d" rx="6"/>',
                $x,
                $length,
                self::HEIGHT - 6
            );
        }

        // 真ん中の線（前回のタイム）。棒の上に重ねる。
        $svg .= sprintf('<rect class="gap-bar__axis" x="%d" y="0" width="2" height="%d"/>', self::MID - 1, self::HEIGHT);

        return $svg . '</svg>';
    }
}
