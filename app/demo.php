<?php
declare(strict_types=1);

/* Demo data: offices with hand-drawn logos, ~30 Kurdistan listings with hand-drawn (ink and watercolour) photos, a planted duplicate,
 * and (only when ffmpeg exists) short demo videos. Used by bin/seed.php --demo and the web installer. */

/** Give a demo office a hand-drawn logo (ring stamp in one of five colours with one of five emblems, see sk_logo). */
function demo_office_logo(int $officeId): ?string
{
    try {
        require_once __DIR__ . '/sketch_scenes.php';
        $colors = [[31, 86, 65], [176, 82, 44], [40, 96, 140], [180, 50, 42], [110, 80, 130]];
        $tmp = sk_logo(9000 + $officeId, $officeId * 3 + intdiv($officeId, 5), $colors[$officeId % count($colors)], 256);
        $im = imagecreatefromjpeg($tmp);
        @unlink($tmp);
        @unlink(substr($tmp, 0, -4));
        $name = bin2hex(random_bytes(16)) . '.webp';
        $ok = $im && imagewebp($im, ensure_upload_dir() . '/' . $name, (int) config('webp_quality'));
        if ($im) {
            imagedestroy($im);
        }
        if (!$ok) {
            return null;
        }
        db()->prepare("UPDATE offices SET logo = ? WHERE id = ? AND (logo IS NULL OR logo = '')")->execute([$name, $officeId]);
        return $name;
    } catch (Throwable $e) {
        error_log('aqarat office logo: ' . $e->getMessage());
        return null;
    }
}

/**
 * A demo listing photo: an ink-and-watercolour sketch of this kind of property as it really looks here
 * (see app/sketch_scenes.php). $k is the photo's position in the listing: cover first, then rooms and other views.
 */
function demo_photo(int $seed, string $type, int $k = 0, bool $farm = false): string
{
    require_once __DIR__ . '/sketch_scenes.php';
    $scenes = sk_scenes_for($type);
    return sk_render($scenes[$k % count($scenes)], $seed, $farm);
}

function demo_log(string $msg): void
{
    if (PHP_SAPI === 'cli') {
        echo rtrim($msg) . PHP_EOL;
    }
}

/**
 * Four offices with hand-drawn logos and ~23 listings that look like today's market (real communities, real asking prices).
 *
 * $examples = true (web installer, Admin → Add example listings, a live site): the offices are flagged as examples —
 *   every card and page says "Example", there are no phone numbers to call, nobody can sign in to them, and
 *   Admin → Remove example listings deletes all of it in one tap.
 * $examples = false (bin/seed.php --demo, local testing): ordinary demo offices with the password "demo-password",
 *   a planted duplicate and (with ffmpeg) demo videos.
 *
 * Examples go in batches of $limit listings (a slow host stops a request after ~30 s); listings already there are
 * skipped. Returns how many example listings are still to add (0 = done).
 */
function seed_demo_data(int $adminId, bool $examples = false, int $limit = PHP_INT_MAX): int
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');

    $cityId = static function (string $en) use ($pdo): int {
        $s = $pdo->prepare('SELECT id FROM cities WHERE name_en = ?');
        $s->execute([$en]);
        return (int) $s->fetchColumn();
    };

    // [name, email, phone, city, address, about, verified]
    $officesDemo = [
        ['نوسینگەی ئاسۆ بۆ خانووبەرە', 'asso@aqarat.local', '0750 111 2233', 'Erbil', 'شەقامی ١٠٠ مەتری، نزیک پارکی سامی عەبدولڕەحمان', "زیاتر لە ١٥ ساڵ ئەزموون لە کڕین و فرۆشتنی خانوو و زەوی لە هەولێر. پسپۆڕ لە پڕۆژەکانی دریم سیتی، گوندی ئیتاڵی و ئێمپایەر.\n\nڕۆژانە ٩ی بەیانی تا ٧ی ئێوارە. سەردانی موڵک بە بێ بەرامبەر.", 1],
        ['نوسینگەی سلێمانی هۆم', 'slemani@aqarat.local', '0770 222 3344', 'Sulaymaniyah', 'گەڕەکی بەختیاری، شەقامی سالم', 'خانوو و شوقە بۆ فرۆشتن و کرێ لە سلێمانی و هەڵەبجە. خزمەتگوزاری متمانەپێکراو و خێرا.', 1],
        ['نوسینگەی دهۆک پڕۆپەرتی', 'duhok@aqarat.local', '0750 333 4455', 'Duhok', 'گەڕەکی ماڵتا، نزیک بازاڕی شار', 'باشترین هەلی وەبەرهێنان لە دهۆک و زاخۆ. زەوی، خانوو و دوکان.', 0],
        ['نوسینگەی عەنکاوە', 'ankawa@aqarat.local', '0751 444 5566', 'Erbil', 'عەنکاوە، شەقامی سەرەکی', 'پسپۆڕ لە ڤێلا و شوقەی کرێ لە عەنکاوە و گوندی ئیتاڵی.', 0],
    ];
    $officeIds = [];
    foreach ($officesDemo as $i => [$name, $em, $ph, $cityEn, $addr, $about, $verified]) {
        if ($examples) {
            $em = 'example-' . ($i + 1) . '@example.invalid';      // never a real inbox
            $ph = '';                                              // no number to call: it is not a real office
        }
        $stmt->execute([$em]);
        $uid = (int) $stmt->fetchColumn();
        if (!$uid) {
            // Example offices get a random password nobody knows: no one can sign in to them on a live site.
            $pw = $examples ? bin2hex(random_bytes(16)) : 'demo-password';
            $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role) VALUES (?,?,?,?, 'agent')")
                ->execute([$name, $em, $ph, password_hash($pw, PASSWORD_ALGO)]);
            $uid = (int) $pdo->lastInsertId();
        }
        $exists = $pdo->prepare('SELECT id FROM offices WHERE user_id = ?');
        $exists->execute([$uid]);
        $oid = (int) $exists->fetchColumn();
        if (!$oid) {
            $pdo->prepare('INSERT INTO offices (user_id, name, slug, about, phone, whatsapp, address, city_id, is_verified, is_example) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$uid, $name, ($examples ? 'example-' : 'office-') . ($i + 1), $about, $ph, $ph, $addr, $cityId($cityEn),
                    $examples ? 0 : $verified, (int) $examples]);      // an example office was never visited: no "verified" badge
            $oid = (int) $pdo->lastInsertId();
            demo_office_logo($oid);
            $pdo->prepare("UPDATE offices SET activated_at = datetime('now'), verified_at = CASE WHEN is_verified = 1 THEN datetime('now') END WHERE id = ?")
                ->execute([$oid]);   // demo offices are paid up
        }
        $officeIds[$i] = ['user' => $uid, 'office' => $oid];
    }
    demo_log('offices: ' . $pdo->query('SELECT COUNT(*) FROM offices')->fetchColumn());

    $done = [];
    if ($examples) {
        $st = $pdo->query('SELECT title FROM properties WHERE user_id IN (SELECT user_id FROM offices WHERE is_example = 1)');
        $done = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    } elseif ((int) $pdo->query('SELECT COUNT(*) FROM properties')->fetchColumn() > 0) {
        demo_log("listings already exist, skipping demo listings\n");
        return 0;
    }

    // Example listings that look like the real market: real communities and neighbourhoods, sizes and asking prices
    // taken from public listings in late 2026 (Dream City, Italian Village, Empire, Qaiwan City, Bakrajo, Kaziwa, Malta …).
    // Sale in dollars, rent mostly in dinar (houses and flats) — a villa for expats and an office are rented in dollars.
    // city => [centre lat, lng]
    $geo = [
        'Erbil' => [36.1911, 44.0092], 'Sulaymaniyah' => [35.5613, 45.4306], 'Duhok' => [36.8669, 42.9503],
        'Halabja' => [35.1779, 45.9861], 'Zakho' => [37.1440, 42.6870],
    ];
    // [office #, city, type, purpose, title, district, project, price, currency, m², beds, baths, deed, furnished, featured, floor, note]
    $listings = [
        [0, 'Erbil', 'house', 'sale', 'خانووی ٢٥٠ مەتری ٥ ژوور لە دریم سیتی', 'دریم سیتی', '', 530000, 'USD', 250, 5, 4, 'tapo', 0, 1, null,
            'خانوویەکی تەواوکراو لە پڕۆژەی دریم سیتی، باخچەی پێشەوە و گەراجی دوو ئۆتۆمبێل.'],
        [0, 'Erbil', 'villa', 'sale', 'ڤێلای ٣٢٠ مەتری لەگەڵ مەلەوانگە لە ئێمپایەر', 'ئێمپایەر', 'ئێمپایەر ڕۆیاڵ ڤێلاز', 690000, 'USD', 320, 5, 5, 'tapo', 0, 1, null,
            'ڤێلایەکی گەورە لە ئێمپایەر، مەلەوانگەی تایبەت، باخچە و ژووری میوان.'],
        [0, 'Erbil', 'house', 'sale', 'خانووی ٢٠٠ مەتری ٤ ژوور لە گوندی ئیتاڵی', 'گوندی ئیتاڵی', 'گوندی ئیتاڵی ١', 255000, 'USD', 200, 4, 3, 'tapo', 0, 0, null,
            'خانوو لە گوندی ئیتاڵی ١، شوێنێکی ئارام و پاسەوانی ٢٤ کاتژمێر.'],
        [0, 'Erbil', 'apartment', 'sale', 'شوقەی ٢ ژوور لە دریم سیتی، نهۆمی ٦', 'دریم سیتی', 'دریم سیتی', 95000, 'USD', 120, 2, 2, 'investment', 0, 0, 6,
            'شوقەی نوێ لە دریم سیتی، دیمەنی کراوە و ئەسانسۆر.'],
        [0, 'Erbil', 'apartment', 'sale', 'شوقەی ٩٧ مەتری لە بولیڤارد', 'شەقامی ١٠٠ مەتری', 'بولیڤارد', 110000, 'USD', 97, 2, 1, 'investment', 0, 0, 9,
            'شوقە لە پڕۆژەی بولیڤارد، نزیک مۆڵ و شەقامی ١٠٠ مەتری.'],
        [0, 'Erbil', 'apartment', 'rent', 'شوقەی ٢ ژوور بە کەلوپەلەوە بۆ کرێ لە عەنکاوە', 'عەنکاوە', '', 900000, 'IQD', 120, 2, 2, null, 1, 0, 4,
            'شوقەیەکی پاک بە کەلوپەلەوە، نزیک شەقامی سەرەکی عەنکاوە.'],
        [0, 'Erbil', 'house', 'rent', 'خانووی ٤ ژوور بۆ کرێ لە بەختیاری', 'بەختیاری', '', 1500000, 'IQD', 200, 4, 3, null, 0, 0, null,
            'خانوویەکی گەورە بۆ خێزان، نزیک قوتابخانە و بازاڕ.'],
        [0, 'Erbil', 'land', 'sale', 'زەوی ٣٠٠ مەتر لە کەسنەزان — تاپۆ', 'کەسنەزان', '', 60000, 'USD', 300, 0, 0, 'tapo', 0, 0, null,
            'زەوی نیشتەجێبوون، تاپۆ، لەسەر شەقامی ١٢ مەتری.'],
        [0, 'Erbil', 'shop', 'rent', 'دوکانی ٦٠ مەتری لەسەر شەقامی ١٠٠ مەتری', 'شەقامی ١٠٠ مەتری', '', 2500000, 'IQD', 60, 0, 1, null, 0, 0, null,
            'دوکان لەسەر شەقامێکی قەرەباڵغ، گونجاو بۆ هەر بازرگانییەک.'],
        [1, 'Sulaymaniyah', 'house', 'sale', 'خانووی ٢٠٠ مەتری ٤ ژوور لە قەیوان سیتی', 'قەیوان سیتی', '', 200000, 'USD', 200, 4, 3, 'tapo', 0, 1, null,
            'خانوو لە قەیوان سیتی، نزیک پارک و مزگەوت، تەواوکاری بەرز.'],
        [1, 'Sulaymaniyah', 'house', 'sale', 'خانووی ٢٠٠ مەتری دوو نهۆم لە بەکرەجۆ', 'بەکرەجۆ', '', 240000, 'USD', 200, 4, 3, 'tapo', 0, 0, null,
            'خانوو لە بەکرەجۆ، دوو نهۆم، باخچە و گەراج.'],
        [1, 'Sulaymaniyah', 'house', 'sale', 'خانووی ٣ ژوور لە کازیوە', 'کازیوە', '', 160000, 'USD', 200, 3, 2, 'tapo', 0, 0, null,
            'خانوویەکی ڕێکخراو لە کازیوە، گونجاو بۆ خێزانی بچووک.'],
        [1, 'Sulaymaniyah', 'apartment', 'sale', 'شوقەی ٣ ژوور لە گوندی ئەڵمانی', 'گوندی ئەڵمانی', 'گوندی ئەڵمانی', 115000, 'USD', 140, 3, 2, 'investment', 0, 0, 3,
            'شوقە لە گوندی ئەڵمانی، پاسەوانی و مۆلیدەی ٢٤ کاتژمێر.'],
        [1, 'Sulaymaniyah', 'apartment', 'rent', 'شوقەی ٣ ژوور بۆ کرێ لە سەرچنار', 'سەرچنار', '', 750000, 'IQD', 130, 3, 2, null, 0, 0, 2,
            'شوقە لە سەرچنار، دیمەنی شاخ و هەوای پاک.'],
        [1, 'Sulaymaniyah', 'house', 'rent', 'خانوو بۆ کرێ لە ڕاپەڕین', 'ڕاپەڕین', '', 800000, 'IQD', 200, 3, 2, null, 0, 0, null,
            'خانوو بۆ کرێ لە ڕاپەڕین، نزیک شەقامی سەرەکی.'],
        [1, 'Halabja', 'house', 'sale', 'خانووی ٢٠٠ مەتری لە هەڵەبجە', 'سەنتەری شار', '', 75000, 'USD', 200, 3, 2, 'tapo', 0, 0, null,
            'خانوو لە ناوەندی هەڵەبجە، تاپۆ، نزیک بازاڕ.'],
        [2, 'Duhok', 'house', 'sale', 'خانووی ٣٠٠ مەتری ٥ ژوور لە ماڵتا', 'ماڵتا', '', 185000, 'USD', 300, 5, 3, 'tapo', 0, 1, null,
            'خانوویەکی گەورە لە ماڵتا، تاپۆ، دوو نهۆم و باخچە.'],
        [2, 'Duhok', 'apartment', 'rent', 'شوقەی ٢ ژوور بۆ کرێ لە ناوەندی دهۆک', 'نەخۆشخانە', '', 550000, 'IQD', 120, 2, 1, null, 0, 0, 3,
            'شوقە بۆ کرێ لە ناوەندی دهۆک، نزیک نەخۆشخانە.'],
        [2, 'Duhok', 'house', 'rent', 'خانوو بۆ کرێ لە شاندۆخا', 'شاندۆخا', '', 600000, 'IQD', 200, 3, 2, null, 0, 0, null,
            'خانوو بۆ کرێ لە شاندۆخا، ئاو و کارەبای بەردەوام.'],
        [2, 'Zakho', 'land', 'sale', 'زەوی ٢٥٠ مەتر لە زاخۆ — تاپۆ', 'بادینان', '', 45000, 'USD', 250, 0, 0, 'tapo', 0, 0, null,
            'زەوی نیشتەجێبوون لە زاخۆ، تاپۆ، گونجاو بۆ دروستکردنی خانوو.'],
        [3, 'Erbil', 'villa', 'rent', 'ڤێلای ٤ ژوور بە کەلوپەلەوە بۆ کرێ لە گوندی ئیتاڵی', 'گوندی ئیتاڵی', 'گوندی ئیتاڵی ٢', 2000, 'USD', 300, 4, 4, null, 1, 1, null,
            'ڤێلای بە کەلوپەلەوە لە گوندی ئیتاڵی، باخچە و پاسەوانی.'],
        [3, 'Erbil', 'office', 'rent', 'ئۆفیسی ١٢٠ مەتری بۆ کرێ لە عەنکاوە', 'عەنکاوە', '', 1200, 'USD', 120, 0, 1, null, 1, 0, 2,
            'ئۆفیسی ئامادە لە عەنکاوە، پارکینگ و ئینتەرنێت.'],
        [3, 'Erbil', 'apartment', 'rent', 'شوقەی ٣ ژوور بۆ کرێ لە گوڵان', 'گوڵان', '', 1100000, 'IQD', 150, 3, 2, null, 0, 0, 5,
            'شوقە لە گوڵان، نزیک ناوەندی شار و بازاڕەکان.'],
    ];
    $common = "\n\nتایبەتمەندییەکان:\n- ئاوی بەردەوام و هێڵی مۆلیدە\n- نزیک قوتابخانە، مزگەوت و بازاڕ\n\nبۆ بینین و زانیاری زیاتر پەیوەندی بکە یان پرسیار بنێرە.";
    $insP = $pdo->prepare("INSERT INTO properties (user_id, city_id, title, description, purpose, type, district, address, project, price, currency,
            rent_period, deed, area, bedrooms, bathrooms, floor, year_built, furnished, features, lat, lng, status, is_featured, views, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'published',?,?, datetime('now', ?), datetime('now', ?))");
    $n = 0;
    mt_srand(7);
    foreach ($listings as $i => [$oi, $cityEn, $type, $purpose, $title, $district, $proj, $price, $currency, $area, $beds, $baths, $deed, $furn, $feat, $floor, $note]) {
        [$lat0, $lng0] = $geo[$cityEn];
        $feats = array_rand(array_flip(PROPERTY_FEATURES), mt_rand(3, 7));
        $age = '-' . mt_rand(0, 40) . ' days';
        if (isset($done[$title])) {
            continue;
        }
        if ($n >= $limit) {
            return count($listings) - count($done) - $n;
        }
        $owner = $officeIds[$oi]['user'];
        $insP->execute([
            $owner, $cityId($cityEn), $title, $note . $common, $purpose, $type, $district, '', $proj, $price, $currency,
            $purpose === 'rent' ? 'monthly' : null, $deed, $area, $beds, $baths, $floor,
            in_array($type, ['land'], true) ? null : mt_rand(2012, 2025), $furn, json_encode(array_values((array) $feats)),
            round($lat0 + (mt_rand(-300, 300) / 10000), 6), round($lng0 + (mt_rand(-400, 400) / 10000), 6),
            $feat, mt_rand(20, 900), $age, $age,
        ]);
        $pid = (int) $pdo->lastInsertId();
        $dist = match_district($cityId($cityEn), $district);
        $pdo->prepare("UPDATE properties SET district_id = ?, confirmed_at = datetime('now') WHERE id = ?")->execute([$dist['id'] ?? null, $pid]);
        $files = [];
        for ($k = 0; $k < ($examples ? 3 : mt_rand(3, 4)); $k++) {
            $tmp = demo_photo($i * 10 + $k, $type, $k, false);
            $files[] = ['name' => "demo$k.jpg", 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp), 'type' => 'image/jpeg'];
        }
        $errs = attach_uploaded_images($pid, $files);
        foreach ($files as $f) {
            @unlink($f['tmp_name']);
            @unlink(substr($f['tmp_name'], 0, -4));
        }
        if ($errs) {
            demo_log(implode("; ", $errs));
        }
        $n++;
    }
    demo_log("demo listings: $n\n");
    if ($examples) {
        return 0;                     // no planted duplicate or test videos on a real site
    }

    // ---- Demo: a "stolen photo" listing (resized + recompressed copy of listing #1's cover) → duplicate detection
    $src = $pdo->query('SELECT filename FROM property_images WHERE property_id = 1 ORDER BY sort_order LIMIT 1')->fetchColumn();
    if ($src) {
        $im = imagecreatefromwebp(config('upload_dir') . '/' . $src);
        $copy = imagescale($im, 1100);
        $tmp = tempnam(sys_get_temp_dir(), 'aqdup') . '.jpg';
        imagejpeg($copy, $tmp, 70);
        $owner = $officeIds[1]['user'];
        $pdo->prepare("INSERT INTO properties (user_id, city_id, title, description, purpose, type, district, price, currency, area, bedrooms, bathrooms, status)
            VALUES (?,?,?,?, 'sale', 'house', 'ڕاستی', 355000, 'USD', 290, 4, 3, 'pending')")
            ->execute([$owner, $cityId('Erbil'), 'خانووی ٤ ژوور — نرخی تایبەت', 'کۆپی وێنە بۆ تاقیکردنەوەی دۆزینەوەی دووبارە.']);
        $dupId = (int) $pdo->lastInsertId();
        attach_uploaded_images($dupId, [['name' => 'copy.jpg', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp), 'type' => 'image/jpeg']]);
        @unlink($tmp);
        @unlink(substr($tmp, 0, -4));
        demo_log('duplicate flags: ' . $pdo->query('SELECT COUNT(*) FROM duplicate_flags')->fetchColumn());
    }

    // ---- Demo videos (only if ffmpeg is available on this machine; the app itself never needs ffmpeg)
    $ffmpeg = PHP_SAPI === 'cli' && function_exists('shell_exec') ? trim((string) shell_exec('command -v ffmpeg 2>/dev/null')) : '';
    if ($ffmpeg !== '') {
        foreach ([1, 4] as $pid) {
            $img = $pdo->query('SELECT filename FROM property_images WHERE property_id = ' . $pid . ' ORDER BY sort_order LIMIT 1')->fetchColumn();
            if (!$img) { continue; }
            $png = tempnam(sys_get_temp_dir(), 'aqv') . '.png';
            imagepng(imagecreatefromwebp(config('upload_dir') . '/' . $img), $png);
            $mp4 = tempnam(sys_get_temp_dir(), 'aqv') . '.mp4';
            // 6-second slow zoom ("Ken Burns") tour, H.264 + faststart so it streams immediately
            shell_exec(escapeshellarg($ffmpeg) . ' -y -loglevel error -loop 1 -i ' . escapeshellarg($png)
                . " -vf \"scale=1600:-2,zoompan=z='min(zoom+0.0015,1.25)':d=150:s=1280x720:fps=25,format=yuv420p\" -t 6 -c:v libx264 -preset veryfast -crf 28 -movflags +faststart "
                . escapeshellarg($mp4) . ' 2>&1');
            if (is_file($mp4) && filesize($mp4) > 0) {
                $errs = attach_uploaded_videos($pid, [['name' => 'tour.mp4', 'tmp_name' => $mp4, 'error' => UPLOAD_ERR_OK, 'size' => filesize($mp4), 'type' => 'video/mp4']]);
                demo_log("demo video for #$pid" . ($errs ? ': ' . implode('; ', $errs) : ''));
            }
            @unlink($png); @unlink($mp4); @unlink(substr($png, 0, -4)); @unlink(substr($mp4, 0, -4));
        }
    }

    return 0;
}

const EXAMPLE_LISTINGS_TOTAL = 23;

/** How many example listings are on the site (offices flagged is_example). */
function example_listing_count(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM properties WHERE user_id IN (SELECT user_id FROM offices WHERE is_example = 1)')->fetchColumn();
}

/** Delete every example office with its listings, photos, logo and account. Real offices are never touched. */
function remove_example_data(): int
{
    $pdo = db();
    $n = 0;
    foreach ($pdo->query('SELECT id, user_id, logo FROM offices WHERE is_example = 1')->fetchAll() as $o) {
        $ids = $pdo->prepare('SELECT id FROM properties WHERE user_id = ?');
        $ids->execute([$o['user_id']]);
        foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            delete_property((int) $pid);
            $n++;
        }
        if ($o['logo']) {
            @unlink(config('upload_dir') . '/' . $o['logo']);
        }
        $pdo->prepare('DELETE FROM offices WHERE id = ?')->execute([$o['id']]);
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'")->execute([$o['user_id']]);
    }
    return $n;
}
