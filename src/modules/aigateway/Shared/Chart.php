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
 * Vẽ biểu đồ cột + đường ngay ở máy chủ, không cần thư viện JS.
 * Chữ, cột và chấm là HTML đặt theo phần trăm nên biểu đồ co giãn theo khung mà cỡ chữ giữ nguyên,
 * chỉ đường nối là SVG. Màu lấy từ biến CSS --chart-* (css/aigateway.css)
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
        $rows = array_values($rows);
        $n = max(1, count($rows));
        // 4 khoảng lưới, mỗi khoảng là một số đẹp để nhãn trục không phải làm tròn
        $barMax = 4 * self::nice(max([0, ...array_map('floatval', array_column($rows, $barKey))]) / 4);
        $lineMax = 4 * (int) ceil(self::nice(max(1, max([0, ...array_map('intval', array_column($rows, $lineKey))]) / 4)));

        $html = '<div class="aigw-chart" role="img" aria-label="' . htmlspecialchars($barName . ' / ' . $lineName) . '"><div class="aigw-chart-plot">';
        for ($i = 0; $i <= 4; $i++) {
            $html .= '<div class="aigw-chart-grid" style="bottom:' . ($i * 25) . '%"><span>' . htmlspecialchars($barFmt($barMax * $i / 4)) . '</span>'
                . '<span>' . number_format($lineMax * $i / 4, 0, ',', '.') . '</span></div>';
        }

        $slot = 100 / $n;
        // Nhãn ngày: khung rộng hiện cách $step ngày, khung hẹp ẩn bớt một nửa
        $step = $n > 16 ? (int) ceil($n / 10) : ($n > 8 ? 2 : 1);
        $points = [];
        $dots = '';
        foreach ($rows as $i => $r) {
            $center = round($slot * $i + $slot / 2, 2);
            $bar = round((float) $r[$barKey] / $barMax * 100, 2);
            $line = round((int) $r[$lineKey] / $lineMax * 100, 2);
            $tip = $r['label'] . ': ' . $barName . ' ' . $barFmt((float) $r[$barKey]) . ', ' . $lineName . ' ' . number_format((int) $r[$lineKey], 0, ',', '.');
            $html .= '<div class="aigw-chart-day" style="left:' . round($slot * $i, 2) . '%;width:' . round($slot, 2) . '%" title="' . htmlspecialchars($tip) . '">'
                . '<i' . ($bar <= 0 ? ' class="is-zero"' : '') . ' style="height:' . $bar . '%"></i>'
                . ($i % $step === 0 ? '<span' . ($i % ($step * 2) !== 0 ? ' class="is-minor"' : '') . '>' . htmlspecialchars($r['label']) . '</span>' : '') . '</div>';
            $points[] = $center . ' ' . round(100 - $line, 2);
            $dots .= '<b class="aigw-chart-dot" style="left:' . $center . '%;bottom:' . $line . '%"></b>';
        }
        if (!empty($points)) {
            $html .= '<svg class="aigw-chart-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="M' . implode(' L', $points) . '" vector-effect="non-scaling-stroke"/></svg>' . $dots;
        }

        return $html . '</div></div>';
    }

    /**
     * Làm tròn lên số đẹp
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
