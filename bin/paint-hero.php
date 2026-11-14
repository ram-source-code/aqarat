<?php
declare(strict_types=1);
/**
 * Paints the watercolour layer that sits under the hand-drawn hero (the ink stays SVG, sharp and theme-coloured).
 * Build time only, GD only, seeded: the same picture on every build.
 *
 *   php bin/paint-hero.php   →  assets/img/hero-wash.webp (light) and hero-wash-dark.webp (dark), 2400 × 600
 *
 * Washes are laid in multiply mode (light) in two passes with wandering edges and a darker rim where pigment pools,
 * offset a few pixels from the ink, with a fine grain where the paper took paint. Muted earth colours; saffron is
 * the one bright accent (the sun and the key). The shapes follow bin/build-art.php (viewBox 1200 × 300); if the
 * drawing moves, move them here too.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
const S = 1.5;                                       // 1200 × 300 drawing → 1800 × 450 pixels
const W = 1200;
const H = 300;
const G = 285;                                       // ground line

// Light: paint on white in multiply, then turn "how much darker than white" into transparency.
// Dark: paint on black, and turn "how much lighter than black" into transparency. Either way the file holds only
// the paint, so it lies on whatever the page colour is.
foreach (['light' => [255, 255, 255], 'dark' => [0, 0, 0]] as $mode => $bg) {
    mt_srand(2026);
    $dark = $mode === 'dark';
    $im = imagecreatetruecolor((int) (W * S), (int) (H * S));
    imagefill($im, 0, 0, imagecolorallocate($im, ...$bg));
    imagealphablending($im, true);
    if (!$dark) {
        imagelayereffect($im, IMG_EFFECT_MULTIPLY);   // pigment darkens what is under it, like real watercolour
    }

    $r = static fn(float $a, float $b): float => $a + (mt_rand() / mt_getrandmax()) * ($b - $a);
    // In the dark, paint glows faintly instead of darkening: lift the colour towards light, lower the opacity.
    $tone = static function (array $c, float $op) use ($dark): array {
        if (!$dark) {
            return [$c, $op];
        }
        return [[(int) ($c[0] * 0.58), (int) ($c[1] * 0.58), (int) ($c[2] * 0.58)], $op * 0.4];
    };
    $col = static fn(array $c, float $op) => imagecolorallocatealpha($im, max(0, min(255, $c[0])), max(0, min(255, $c[1])), max(0, min(255, $c[2])), (int) round(127 * (1 - max(0, min(1, $op)))));
    $px = static fn(array $pts): array => array_merge(...array_map(static fn($p) => [(int) round($p[0] * S), (int) round($p[1] * S)], $pts));

    /** Subdivide and push each point a little: the edge a loaded brush leaves. */
    $wander = static function (array $poly, float $amt) use ($r): array {
        $out = [];
        $n = count($poly);
        for ($i = 0; $i < $n; $i++) {
            [$ax, $ay] = $poly[$i];
            [$bx, $by] = $poly[($i + 1) % $n];
            $steps = max(1, (int) (hypot($bx - $ax, $by - $ay) / 9));
            for ($k = 0; $k < $steps; $k++) {
                $t = $k / $steps;
                $out[] = [$ax + ($bx - $ax) * $t + $r(-$amt, $amt), $ay + ($by - $ay) * $t + $r(-$amt, $amt)];
            }
        }
        return $out;
    };

    /** A wash: two passes, jittered edges, a darker rim, offset from the ink. */
    $wash = static function (array $poly, array $c, float $op, float $jit = 1.6) use ($im, $wander, $r, $tone, $col, $px): void {
        [$c, $op] = $tone($c, $op);
        $dx = $r(1.0, 1.6) * ($r(0, 1) > 0.5 ? 1 : -1);
        $dy = $r(0.6, 1.2);
        $poly = array_map(static fn($p) => [$p[0] + $dx, $p[1] + $dy], $poly);
        foreach ([[$jit, $op * 0.62], [$jit * 0.55, $op * 0.45]] as [$j, $o]) {
            $w = $wander($poly, $j);
            imagefilledpolygon($im, $px($w), $col($c, $o));
        }
        // pigment pools at the rim as it dries
        $rim = $wander($poly, $jit * 0.6);
        imagesetthickness($im, (int) (1.4 * S));
        $rc = $col([(int) ($c[0] * 0.82), (int) ($c[1] * 0.82), (int) ($c[2] * 0.84)], $op * 0.35);
        $n = count($rim);
        $from = mt_rand(0, $n - 1);
        $len = (int) ($n * $r(0.55, 0.95));
        for ($k = 0; $k < $len; $k++) {
            $a = $rim[($from + $k) % $n];
            $b = $rim[($from + $k + 1) % $n];
            imageline($im, (int) ($a[0] * S), (int) ($a[1] * S), (int) ($b[0] * S), (int) ($b[1] * S), $rc);
        }
        imagesetthickness($im, 1);
    };
    $man = static fn(float $dx, float $h): array => [828 + $dx, G - $h];
    $M = static fn(array $list): array => array_map(static fn($q) => $man($q[0], $q[1]), $list);
    /** A graded wash, top → bottom, laid row by row (no strips), its lower edge wandering a little. */
    $band = static function (float $y0, float $y1, array $c, float $op, float $fadeTo = 0.0, float $wobble = 4) use ($im, $tone, $col, $r): void {
        [$c, $k] = $tone($c, 1.0);                                       // the dark version's opacity factor
        $edge = [];
        for ($x = 0; $x <= W; $x += 20) {
            $edge[$x] = $r(-$wobble, $wobble);
        }
        for ($py = (int) ($y0 * S); $py < (int) ($y1 * S); $py++) {           // [y0, y1): bands meet without a doubled row
            $t = ($py / S - $y0) / max(1, $y1 - $y0);
            $o = ($op + ($fadeTo - $op) * $t) * $k;
            for ($x = 0; $x < W; $x += 20) {
                $lim = $y1 + $edge[$x] + ($edge[$x + 20] ?? 0) * 0.5;
                if ($py / S <= $lim && $o > 0.005) {
                    imageline($im, (int) ($x * S), $py, (int) (($x + 20) * S) - 1, $py, $col($c, $o));
                }
            }
        }
    };
    /** A soft radial glow: many faint ellipses, densest at the centre. */
    $glow = static function (float $cx, float $cy, float $rx, float $ry, array $c, float $op) use ($im, $tone, $col): void {
        [$c, $op] = $tone($c, $op);
        $n = 14;
        for ($i = $n; $i >= 1; $i--) {
            imagefilledellipse($im, (int) ($cx * S), (int) ($cy * S), (int) (2 * $rx * S * $i / $n), (int) (2 * $ry * S * $i / $n), $col($c, $op / $n * 1.6));
        }
    };
    /** Lift paint out (back to bare paper) where a foreground shape will be painted: no muddy layers under it. */
    $lift = static function (array $poly) use ($im, $px, $bg, $dark): void {
        imagelayereffect($im, IMG_EFFECT_REPLACE);
        imagefilledpolygon($im, $px($poly), imagecolorallocate($im, ...$bg));
        if (!$dark) {
            imagelayereffect($im, IMG_EFFECT_MULTIPLY);
        }
    };
    // ── sky: a light cool wash, graded to nothing; warmth round the sun
    $band(0, 34, [196, 212, 222], 0.0, 0.45, 0);                          // fades in from the top edge…
    $band(34, 100, [196, 212, 222], 0.45, 0.0, 6);                        // …and out towards the hills
    $glow(560, 58, 120, 70, [246, 222, 170], 0.55);

    // ── the Zagros, pale violet-grey, fading to the plain
    $ridge = [[0, 176], [60, 150], [118, 162], [180, 126], [246, 148], [310, 118], [372, 142], [440, 124], [520, 150], [600, 132],
              [680, 150], [760, 116], [840, 140], [905, 124], [980, 146], [1050, 118], [1120, 140], [1200, 126]];
    $wash([...$ridge, [1220, 210], [-20, 210]], [190, 186, 204], 0.4, 2.0);
    $wash([...array_map(static fn($p) => [$p[0], $p[1] + 24], $ridge), [1220, 214], [-20, 214]], [176, 172, 190], 0.18, 2.0);
    $band(205, 240, [190, 186, 204], 0.3, 0.0, 3);                          // the hills melt into the plain

    // ── earth along the ground
    $band(258, 285, [214, 196, 158], 0.12, 0.5, 2);
    $band(285, 300, [214, 196, 158], 0.5, 0.0, 0);                        // and fades out below the ground line

    // ── lift out the foreground shapes before painting them (keeps their colours clean)
    $lift([[92, G], [126, 266], [160, 228], [184, 186], [200, 158], [214, 152], [214, 108], [436, 104], [436, 70], [494, 70], [494, 104], [686, 110], [686, 152], [692, 158], [712, 186], [738, 228], [772, 266], [808, G]]);
    foreach ([   // the man: exactly the shapes that will be painted, so no white halo is left round him
        [[-24, 86], [-28, 70], [-29.5, 50], [-27, 30], [-21, 17], [-15, 11], [-6, 11], [0, 28], [6, 11], [15, 11], [21, 17], [27, 30], [29.5, 50], [28, 70], [24, 86]],
        [[-27, 134], [-7, 138], [0, 126], [7, 138], [27, 134], [26, 102], [-26, 102]],
        [[-27, 134], [-35, 112], [-31, 102], [-4, 116], [-2, 124], [-25, 118]], [[27, 134], [35, 112], [36, 84], [29, 84], [29, 110], [25, 118]],
        [[-25, 86], [25, 86], [26, 102], [-26, 102]], [[-23, 88], [-17, 88], [-18, 62], [-25, 63]],
        [[-8.5, 158], [8.5, 158], [9.5, 150], [6, 142], [0, 140], [-6, 142], [-9.5, 150]], [[-3, 141], [3, 141], [3, 136], [-3, 136]],
        [[-11, 157], [-12, 163], [-9, 169], [0, 172], [9, 169], [12, 163], [11, 157]],
    ] as $shape) {
        $lift($M($shape));
    }
    $lift([[961, G], [961, 202], [968, 96], [1002, 92], [1009, 202], [1009, G]]);
    foreach ([[1044, 150, 46], [1096, 116, 44], [1146, 176, 50]] as [$bx, $by, $bw]) {
        $lift([[$bx, G], [$bx, $by], [$bx + $bw, $by], [$bx + $bw, G]]);
    }

    // ── the Citadel: sandy tell, the east glacis in shadow, warm brick façades
    $wash([[88, G], [126, 266], [160, 228], [184, 186], [200, 158], [214, 152], [676, 152], [692, 158], [712, 186], [738, 228], [772, 266], [812, G]], [226, 204, 160], 0.62);
    $wash([[676, 154], [700, 170], [730, 222], [790, G], [740, G], [712, 220], [690, 180]], [168, 148, 120], 0.4);
    $wash([[108, G], [150, 240], [182, 192], [204, 156], [200, 200], [170, 252], [160, G]], [196, 176, 140], 0.3);
    $wash([[214, 152], [214, 112], [436, 106], [436, 152]], [222, 188, 140], 0.62);
    $wash([[494, 152], [494, 106], [686, 112], [686, 152]], [222, 188, 140], 0.62);
    $wash([[214, 132], [436, 128], [436, 152], [214, 152]], [196, 160, 118], 0.28);                // shade low on the walls
    $wash([[494, 128], [686, 132], [686, 152], [494, 152]], [196, 160, 118], 0.28);
    $wash([[436, 152], [436, 78], [452, 70], [478, 70], [494, 78], [494, 152]], [212, 176, 130], 0.7); // the South Gate
    $wash([[452, 152], [452, 120], [462, 104], [472, 120], [472, 152]], [96, 78, 66], 0.55);            // its dark portal
    $wash([[414, G], [438, 152], [462, 152], [486, G]], [232, 216, 186], 0.5);                       // the ramp
    $wash([[462, 152], [486, G], [472, G], [455, 160]], [196, 176, 140], 0.3);

    // ── the Kurdistan sun: the one bright colour
    $disc = [];
    for ($k = 0; $k < 18; $k++) {
        $a = $k / 18 * M_PI * 2;
        $disc[] = [560 + cos($a) * 17, 58 + sin($a) * 17];
    }
    $wash($disc, [242, 168, 34], 0.9, 1.0);
    for ($k = 0; $k < 21; $k++) {
        $a = -M_PI / 2 + $k * 2 * M_PI / 21;
        $wash([[560 + cos($a - 0.09) * 19, 58 + sin($a - 0.09) * 19], [560 + cos($a) * 34, 58 + sin($a) * 34], [560 + cos($a + 0.09) * 19, 58 + sin($a + 0.09) * 19]], [244, 178, 52], 0.75, 0.5);
    }

    // ── the Mudhafaria minaret: baked brick
    $wash([[961, G], [961, 210], [1009, 210], [1009, G]], [198, 150, 108], 0.6);
    $wash([[968, 202], [973, 96], [997, 92], [1002, 202]], [204, 160, 116], 0.55);
    $wash([[955, 210], [955, 202], [1015, 202], [1015, 210]], [176, 128, 92], 0.5);

    // ── today's towers: limestone and glass
    foreach ([[1044, 150, 46], [1096, 116, 44], [1146, 176, 50]] as [$bx, $by, $bw]) {
        $wash([[$bx, G], [$bx, $by], [$bx + $bw, $by], [$bx + $bw, G]], [214, 210, 198], 0.5);
        $wash([[$bx + $bw * 0.6, G], [$bx + $bw * 0.6, $by], [$bx + $bw, $by], [$bx + $bw, G]], [178, 184, 186], 0.28);
    }

    // ── poplars
    foreach ([[38, 0.95], [58, 1.15], [918, 0.9], [936, 1.1], [1196, 0.8]] as [$tx, $s]) {
        $h = 66 * $s;
        $leaf = [];
        for ($k = 0; $k < 14; $k++) {
            $a = $k / 14 * M_PI * 2;
            $leaf[] = [$tx + cos($a) * 8 * $s, G - 14 - $h / 2 + sin($a) * $h / 2];
        }
        $wash($leaf, [146, 166, 116], 0.6, 1.2);
    }

    // ── the man in Kurdish dress
    $wash($M([[-24, 86], [-28, 70], [-29.5, 50], [-27, 30], [-21, 17], [-15, 11], [-6, 11], [0, 28], [6, 11], [15, 11], [21, 17], [27, 30], [29.5, 50], [28, 70], [24, 86]]), [150, 138, 112], 0.62, 0.9);   // sharwal
    $wash($M([[6, 80], [20, 76], [26, 50], [18, 16], [10, 14], [14, 50]]), [118, 106, 86], 0.25, 0.6);                    // its shadowed side
    $wash($M([[-27, 134], [-7, 138], [0, 126], [7, 138], [27, 134], [26, 102], [-26, 102]]), [128, 118, 96], 0.62, 0.8);  // kawa
    $wash($M([[-27, 134], [-35, 112], [-31, 102], [-4, 116], [-2, 124], [-25, 118]]), [128, 118, 96], 0.55, 0.6);      // right sleeve
    $wash($M([[27, 134], [35, 112], [36, 84], [29, 84], [29, 110], [25, 118]]), [128, 118, 96], 0.55, 0.6);            // left sleeve
    $wash($M([[-3, 138], [3, 138], [3, 104], [-3, 104]]), [236, 230, 214], 0.45, 0.4);                                // shirt
    $wash($M([[-25, 86], [25, 86], [26, 102], [-26, 102]]), [182, 82, 62], 0.72, 0.6);                                  // pshtên, madder
    $wash($M([[-23, 88], [-17, 88], [-18, 62], [-25, 63]]), [182, 82, 62], 0.68, 0.5);
    $wash($M([[-8.5, 158], [8.5, 158], [9.5, 150], [6, 142], [0, 140], [-6, 142], [-9.5, 150]]), [224, 184, 150], 0.6, 0.4);   // face
    $wash($M([[-3, 126], [6, 127], [9, 122], [7, 117], [-2, 117]]), [224, 184, 150], 0.6, 0.3);                       // hand on the heart
    $wash($M([[29, 86], [37, 86], [37, 76], [29, 76]]), [224, 184, 150], 0.55, 0.3);                                   // other hand
    $wash($M([[-11, 157], [-12, 163], [-9, 169], [0, 172], [9, 169], [12, 163], [11, 157]]), [176, 176, 172], 0.55, 0.4);   // jamana
    $wash($M([[-17, 0], [-17, 8], [-4, 8], [2, 2]]), [226, 220, 204], 0.5, 0.4);                                       // klash
    $wash($M([[4, 0], [4, 8], [17, 8], [24, 2]]), [226, 220, 204], 0.5, 0.4);
    $wash($M([[31, 74], [37, 74], [36, 52], [32, 52]]), [242, 168, 34], 0.85, 0.3);                                    // the key, saffron
    $wash($M([[-34, 0], [34, 0], [30, -3], [-30, -3]]), [150, 140, 120], 0.25, 1.0);                                     // his shadow

    // ── finish: fine grain where the paper took paint; the side edges fade out; paint → colour + transparency
    $wpx = (int) (W * S);
    $hpx = (int) (H * S);
    $fade = 80 * S;
    $bayer = [[0, 8, 2, 10], [12, 4, 14, 6], [3, 11, 1, 9], [15, 7, 13, 5]];
    $bayer = array_map(static fn($row) => array_map(static fn($v) => ($v + 0.5) / 16, $row), $bayer);
    $grainMap = [];
    for ($gy = 0; $gy <= intdiv($hpx, 8); $gy++) {
        for ($gx = 0; $gx <= intdiv($wpx, 8); $gx++) {
            $grainMap[$gy][$gx] = 1 + (mt_rand(0, 100) - 50) / 50 * 0.035;
        }
    }
    $out = imagecreatetruecolor($wpx, $hpx);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    $clear = imagecolorallocatealpha($out, 0, 0, 0, 127);
    imagefill($out, 0, 0, $clear);
    for ($y = 0; $y < $hpx; $y++) {
        for ($x = 0; $x < $wpx; $x++) {
            $c = imagecolorat($im, $x, $y);
            $rgb = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
            // how much paint is here: distance from the blank sheet
            $amount = $dark ? max($rgb) / 255 : 1 - min($rgb) / 255;
            if ($amount < 0.012) {
                continue;
            }
            $edge = min(1.0, min($x, $wpx - 1 - $x) / $fade);
            $edge = $edge * $edge * (3 - 2 * $edge);
            // pigment settles unevenly in the paper's tooth: a coarse grain in the colour (not in the transparency,
            // which must stay smooth to compress well)
            $grain = $grainMap[intdiv($y, 8)][intdiv($x, 8)];
            $alpha = min(1.0, $amount * 1.15) * $edge;
            $alpha = floor($alpha * 16 + $bayer[$y & 3][$x & 3]) / 16;      // 16 levels, ordered-dithered: small file, no contour lines
            $alpha = min(1.0, $alpha);
            // the colour that, laid at this opacity on the blank sheet, gives the painted pixel
            $a0 = max(0.001, min(1.0, $amount * 1.15));
            $col = array_map(static fn($v, $b) => (int) max(0, min(255, round(($b + ($v - $b) / $a0) * $grain))), $rgb, $bg);
            imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $col[0], $col[1], $col[2], (int) round(127 * (1 - $alpha))));
        }
    }
    imagedestroy($im);
    $im = $out;
    $file = "$root/assets/img/hero-wash" . ($dark ? '-dark' : '') . '.webp';
    imagewebp($im, $file, 60);
    imagedestroy($im);
    echo basename($file) . '  ' . number_format(filesize($file) / 1024, 1) . " KB\n";
}
