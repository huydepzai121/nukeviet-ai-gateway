<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

namespace NukeViet\Module\aigateway\Shared;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Vẽ biểu đồ cột + đường dạng SVG ngay ở máy chủ, không cần thư viện JS
 */
class Chart
{
    /**
     * @param array    $rows     mỗi phần tử có label, giá trị cột, giá trị đường
     * @param string   $barKey   khóa giá trị cột (chi phí)
     * @param string   $lineKey  khóa giá trị đường (số request)
     * @param callable $barFmt   định dạng nhãn trục trái
     * @param string   $barName  tên chuỗi cột (hiện khi rê chuột)
     * @param string   $lineName tên chuỗi đường
     */
    public static function barLine(array $rows, string $barKey, string $lineKey, callable $barFmt, string $barName, string $lineName): string
    {
        $w = 760;
        $h = 280;
        $pl = 64;
        $pr = 44;
        $pt = 16;
        $pb = 34;
        $cw = $w - $pl - $pr;
        $ch = $h - $pt - $pb;
        $n = max(1, count($rows));
        $maxBar = 0.0;
        $maxLine = 0;
        foreach ($rows as $r) {
            $maxBar = max($maxBar, (float) $r[$barKey]);
            $maxLine = max($maxLine, (int) $r[$lineKey]);
        }
        $maxBar = self::nice($maxBar);
        $maxLine = (int) self::nice((float) max(4, $maxLine));
        $id = 'g' . substr(md5(uniqid('', true)), 0, 6);

        $svg = '<svg class="aigw-svgchart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" role="img" aria-label="' . htmlspecialchars($barName . ' / ' . $lineName) . '">';
        $svg .= '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#14b8a6"/><stop offset="1" stop-color="#5eead4" stop-opacity=".55"/></linearGradient></defs>';

        // Lưới và nhãn trục
        for ($i = 0; $i <= 4; $i++) {
            $y = $pt + $ch - $ch * $i / 4;
            $svg .= '<line x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '" class="aigw-svgchart-grid"/>';
            $svg .= '<text x="' . ($pl - 8) . '" y="' . round($y + 4, 1) . '" text-anchor="end" class="aigw-svgchart-axis">' . htmlspecialchars($barFmt($maxBar * $i / 4)) . '</text>';
            $svg .= '<text x="' . ($w - $pr + 8) . '" y="' . round($y + 4, 1) . '" class="aigw-svgchart-axis">' . number_format($maxLine * $i / 4, 0, ',', '.') . '</text>';
        }

        $slot = $cw / $n;
        $bw = max(4, min(30, $slot * 0.56));
        $points = [];
        $step = $n > 16 ? (int) ceil($n / 10) : ($n > 8 ? 2 : 1);
        foreach (array_values($rows) as $i => $r) {
            $cx = $pl + $slot * $i + $slot / 2;
            $bh = $maxBar > 0 ? $ch * (float) $r[$barKey] / $maxBar : 0;
            $tip = htmlspecialchars($r['label'] . ': ' . $barName . ' ' . $barFmt((float) $r[$barKey]) . ', ' . $lineName . ' ' . number_format((int) $r[$lineKey], 0, ',', '.'));
            $svg .= '<g><title>' . $tip . '</title>';
            $svg .= '<rect x="' . round($cx - $bw / 2, 1) . '" y="' . round($pt + $ch - max($bh, 1.5), 1) . '" width="' . round($bw, 1) . '" height="' . round(max($bh, 1.5), 1) . '" rx="4" fill="url(#' . $id . ')"' . ($bh <= 0 ? ' opacity=".25"' : '') . '/>';
            $svg .= '</g>';
            $points[] = [round($cx, 1), round($pt + $ch - ($maxLine > 0 ? $ch * (int) $r[$lineKey] / $maxLine : 0), 1)];
            if ($i % $step === 0) {
                $svg .= '<text x="' . round($cx, 1) . '" y="' . ($h - 10) . '" text-anchor="middle" class="aigw-svgchart-axis">' . htmlspecialchars($r['label']) . '</text>';
            }
        }
        if (!empty($points)) {
            $d = '';
            foreach ($points as $k => $p) {
                $d .= ($k ? ' L' : 'M') . $p[0] . ' ' . $p[1];
            }
            $svg .= '<path d="' . $d . '" class="aigw-svgchart-line"/>';
            foreach ($points as $p) {
                $svg .= '<circle cx="' . $p[0] . '" cy="' . $p[1] . '" r="3.5" class="aigw-svgchart-dot"/>';
            }
        }
        $svg .= '</svg>';

        return $svg;
    }

    /**
     * Làm tròn giá trị lớn nhất lên số đẹp
     */
    private static function nice(float $v): float
    {
        if ($v <= 0) {
            return 1;
        }
        $exp = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($v <= $m * $exp) {
                return $m * $exp;
            }
        }

        return 10 * $exp;
    }
}
