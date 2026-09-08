<?php
/**
 * StayRent - Shared test-image generator.
 *
 * Produces a VALID, professional-looking property placeholder PNG (sky gradient
 * + building silhouette + photographic dither) sized to land between
 * PROPERTY_IMAGE_MIN_SIZE (300KB) and PROPERTY_IMAGE_MAX_SIZE (1MB).
 *
 * The generated file is a clean, self-contained PNG — imagepng() writes the
 * whole PNG (magic + IHDR + IDAT + IEND) with no bytes appended after the IEND
 * chunk, so browsers always decode it as a real image.
 *
 * A per-call seed makes each file distinct while staying visually consistent.
 */

if (!function_exists('sr_gen_placeholder')) {
    /**
     * Write a valid placeholder PNG to $path.
     *
     * @return string the absolute $path (for chaining)
     */
    function sr_gen_placeholder(string $path, int $seed = 0): string
    {
        $w = 1100;
        $h = 825;             // ~655KB default; comfortably over 300KB, under 1MB
        $img = imagecreatetruecolor($w, $h);

        mt_srand($seed > 0 ? $seed : (int)(microtime(true) * 1000));

        // Sky gradient (vertical)
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $r = (int)(185 - (120 * $t));
            $g = (int)(205 - (95 * $t));
            $b = (int)(238 - (75 * $t));
            $line = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $w, $y, $line);
        }

        // Sun
        $sun = imagecolorallocate($img, 255, 240, 170);
        imagefilledellipse($img, (int)($w * 0.78), (int)($h * 0.16), (int)($w * 0.16), (int)($w * 0.16), $sun);

        // Ground
        $groundY = (int)($h * 0.78);
        for ($y = $groundY; $y < $h; $y++) {
            $line = imagecolorallocate($img, 72, 132, 72);
            imageline($img, 0, $y, $w, $y, $line);
        }

        // Building silhouette
        $bld  = imagecolorallocate($img, 38, 52, 92);
        $bw   = (int)($w * 0.56);
        $bh   = (int)($w * 0.42);
        $bx   = (int)(($w - $bw) / 2);
        $by   = (int)($h * 0.18);
        imagefilledrectangle($img, $bx, $by, $bx + $bw, $by + $bh, $bld);

        // Roof
        $roof = imagecolorallocate($img, 30, 40, 74);
        imagefilledrectangle($img, $bx - 8, $by - 4, $bx + $bw + 8, $by + 2, $roof);

        // Windows grid
        $winOn  = imagecolorallocate($img, 255, 240, 175);
        $winOff = imagecolorallocate($img, 96, 116, 164);
        $cols = 9;
        $rows = 8;
        $cedge = 10;
        $bd = 14;
        for ($r = 0; $r < $rows; $r++) {
            for ($c = 0; $c < $cols; $c++) {
                $wx = $bx + $cedge + (int)((($bw - $cedge * 2 - $bd * ($cols - 1)) / $cols) * $c) + $bd * $c;
                $wy = $by + $cedge + (int)((($bh - $cedge * 2 - $bd * ($rows - 1)) / $rows) * $r) + $bd * $r;
                $ww = (int)(($bw - $cedge * 2 - $bd * ($cols - 1)) / $cols) - 2;
                $wh = (int)(($bh - $cedge * 2 - $bd * ($rows - 1)) / $rows) - 2;
                $col = (($r + $c + $seed) % 3 === 0) ? $winOn : $winOff;
                if ($ww > 1 && $wh > 1) {
                    imagefilledrectangle($img, $wx, $wy, $wx + $ww, $wy + $wh, $col);
                }
            }
        }

        // Photographic dither/texture (fine noise over the whole frame) — keeps the
        // image compressing to a realistic photo-like size without corruption.
        $t1 = imagecolorallocatealpha($img, 255, 255, 255, 118);
        $t2 = imagecolorallocatealpha($img, 20, 10, 60, 118);
        $count = (int)($w * $h * 0.55);
        for ($i = 0; $i < $count; $i++) {
            imagesetpixel($img, mt_rand(0, $w - 1), mt_rand(0, $h - 1), ($i % 2) ? $t1 : $t2);
        }

        imagepng($img, $path, 6);
        imagedestroy($img);
        mt_srand();

        return $path;
    }
}
