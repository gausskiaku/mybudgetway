<?php

namespace App\Modules\Insights\Support;

/**
 * A round gauge (ring + percentage) as a PNG, for emails: most mail apps do
 * not show SVG, so the ring is drawn with GD, supersampled for smooth edges.
 */
class GaugeImage
{
    public const SIZE = 208; // displayed at 104 px (sharp on high-density screens)

    private const SCALE = 4;

    public static function available(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagettftext') && is_file(self::font());
    }

    /**
     * @param  int  $pct  0 and up (above 100 the ring is full)
     * @param  string  $color  #RRGGBB
     */
    public static function png(int $pct, string $color): string
    {
        $big = self::SIZE * self::SCALE;
        $img = imagecreatetruecolor($big, $big);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
        imagealphablending($img, true);

        $c = $big / 2;
        $outer = $big - 8 * self::SCALE;
        $thickness = 24 * self::SCALE;
        $inner = $outer - 2 * $thickness;

        // Track, then the coloured arc from the top, clockwise.
        imagefilledellipse($img, (int) $c, (int) $c, $outer, $outer, self::rgb($img, '#E7ECE9'));
        $sweep = (int) round(min(100, max(0, $pct)) * 3.6);
        if ($sweep >= 360) {
            imagefilledellipse($img, (int) $c, (int) $c, $outer, $outer, self::rgb($img, $color));
        } elseif ($sweep > 0) {
            imagefilledarc($img, (int) $c, (int) $c, $outer, $outer, -90, -90 + $sweep, self::rgb($img, $color), IMG_ARC_PIE);
        }
        // Hole: transparent, so the ring sits on any background.
        imagealphablending($img, false);
        imagefilledellipse($img, (int) $c, (int) $c, $inner, $inner, imagecolorallocatealpha($img, 255, 255, 255, 127));
        imagealphablending($img, true);

        // Percentage in the middle.
        $text = $pct.' %';
        $size = (mb_strlen($text) > 4 ? 23 : 28) * self::SCALE; // "100 %" must stay inside the ring
        $box = imagettfbbox($size, 0, self::font(), $text);
        $w = $box[2] - $box[0];
        $h = $box[1] - $box[7];
        imagettftext($img, $size, 0, (int) ($c - $w / 2 - $box[0]), (int) ($c + $h / 2), self::rgb($img, '#111417'), self::font(), $text);

        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagesavealpha($out, true);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, self::SIZE, self::SIZE, $big, $big);

        ob_start();
        imagepng($out, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($out);

        return $png;
    }

    private static function font(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
    }

    private static function rgb($img, string $hex): int
    {
        return imagecolorallocate($img, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
    }
}
