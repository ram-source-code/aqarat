<?php
declare(strict_types=1);
/**
 * Stamp every file that assets/css/app.css loads (fonts, icons, ornaments) with ?v=<first 8 of its md5> — the same
 * version asset() gives files referenced from PHP. Those files are cached for a year on phones (and by the installed
 * app), so without a version a changed font or icon would stay old for a year.
 *
 *   php bin/version-assets.php           update the CSS (run after changing a font, icon or ornament)
 *   php bin/version-assets.php --check   exit 1 if any reference is out of date (tests/run-all.sh runs this)
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$css = dirname(__DIR__) . '/assets/css/app.css';
$dir = dirname($css);
$src = (string) file_get_contents($css);
$stale = [];
$out = preg_replace_callback('#url\("?(\.\./[^")?]+)(?:\?v=[a-f0-9]*)?"?\)#', static function (array $m) use ($dir, &$stale): string {
    $file = realpath($dir . '/' . $m[1]);
    if ($file === false) {
        fwrite(STDERR, "missing: {$m[1]}\n");
        return $m[0];
    }
    $want = 'url("' . $m[1] . '?v=' . substr((string) md5_file($file), 0, 8) . '")';
    if ($want !== $m[0]) {
        $stale[] = $m[1];
    }
    return $want;
}, $src);
if (in_array('--check', $argv, true)) {
    if ($stale) {
        fwrite(STDERR, "out of date in app.css: " . implode(', ', array_unique($stale)) . "\nrun: php bin/version-assets.php\n");
        exit(1);
    }
    echo "asset versions ok\n";
    exit(0);
}
file_put_contents($css, $out);
echo $stale ? 'updated: ' . implode(', ', array_unique($stale)) . "\n" : "already up to date\n";
