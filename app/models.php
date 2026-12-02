<?php
declare(strict_types=1);

/**
 * Data access for properties. All SQL uses bound parameters.
 */

/**
 * Places, the way people here think of them: the main cities (governorate centres) first, each with the towns
 * that belong to it. [Kurdish, Arabic, English, main city (English) or null]. Neighbourhoods live in `districts`.
 */
const KURDISTAN_CITIES = [
    ['هەولێر', 'أربيل', 'Erbil', null],
    ['سلێمانی', 'السليمانية', 'Sulaymaniyah', null],
    ['دهۆک', 'دهوك', 'Duhok', null],
    ['هەڵەبجە', 'حلبجة', 'Halabja', null],
    ['کەرکووک', 'كركوك', 'Kirkuk', null],
    // Erbil
    ['سۆران', 'سوران', 'Soran', 'Erbil'], ['کۆیە', 'كويسنجق', 'Koya', 'Erbil'], ['شەقڵاوە', 'شقلاوة', 'Shaqlawa', 'Erbil'],
    ['خەبات', 'خبات', 'Khabat', 'Erbil'], ['چۆمان', 'جومان', 'Choman', 'Erbil'], ['مێرگەسۆر', 'ميركسور', 'Mergasor', 'Erbil'],
    // Sulaymaniyah
    ['ڕانیە', 'رانية', 'Ranya', 'Sulaymaniyah'], ['کەلار', 'كلار', 'Kalar', 'Sulaymaniyah'], ['چەمچەماڵ', 'جمجمال', 'Chamchamal', 'Sulaymaniyah'],
    ['دەربەندیخان', 'دربندخان', 'Darbandikhan', 'Sulaymaniyah'], ['پێنجوێن', 'بنجوين', 'Penjwen', 'Sulaymaniyah'],
    ['سەید سادق', 'سيد صادق', 'Said Sadiq', 'Sulaymaniyah'], ['قەڵادزێ', 'قلعة دزة', 'Qaladiza', 'Sulaymaniyah'],
    // Duhok
    ['زاخۆ', 'زاخو', 'Zakho', 'Duhok'], ['ئاکرێ', 'عقرة', 'Akre', 'Duhok'], ['ئامێدی', 'العمادية', 'Amedi', 'Duhok'],
    ['سێمێل', 'سميل', 'Semel', 'Duhok'], ['شێخان', 'الشيخان', 'Shekhan', 'Duhok'],
    // Halabja
    ['خورماڵ', 'خورمال', 'Khurmal', 'Halabja'], ['بیارە', 'بيارة', 'Byara', 'Halabja'],
];

/** Create or update the places above (names, which main city a town belongs to, order). Safe to run again. */
function seed_cities(): void
{
    $slug = static fn(string $en): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($en)), '-');
    $ins = db()->prepare('INSERT INTO cities (name_ku, name_ar, name_en, slug) VALUES (?,?,?,?)
        ON CONFLICT(slug) DO UPDATE SET name_ku = excluded.name_ku, name_ar = excluded.name_ar');
    foreach (KURDISTAN_CITIES as [$ku, $ar, $en]) {
        $ins->execute([$ku, $ar, $en, $slug($en)]);
    }
    $set = db()->prepare('UPDATE cities SET parent_id = (SELECT id FROM cities WHERE slug = ?), sort = ? WHERE slug = ?');
    foreach (KURDISTAN_CITIES as $i => [, , $en, $parent]) {
        $set->execute([$parent ? $slug($parent) : null, $i, $slug($en)]);
    }
}

const PROPERTY_SELECT = "
    SELECT p.*, c.name_ar AS city_ar, c.name_en AS city_en, c.name_ku AS city_ku,
           u.name AS owner_name, u.phone AS owner_phone, u.role AS owner_role,
           o.id AS office_id, o.name AS office_name, o.slug AS office_slug, o.logo AS office_logo,
           o.is_verified AS office_verified, o.phone AS office_phone, o.whatsapp AS office_whatsapp,
           COALESCE(o.is_example, 0) AS office_example,
           (SELECT thumb FROM property_images i WHERE i.property_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover_thumb,
           (SELECT color FROM property_images i WHERE i.property_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover_color,
           (SELECT COUNT(*) FROM property_images i WHERE i.property_id = p.id) AS image_count,
           dd.name_ku AS district_ku, dd.name_ar AS district_ar, dd.name_en AS district_en
    FROM properties p
    LEFT JOIN cities c ON c.id = p.city_id
    LEFT JOIN districts dd ON dd.id = p.district_id
    JOIN users u ON u.id = p.user_id
    LEFT JOIN offices o ON o.user_id = p.user_id
";

/** Build an FTS5 MATCH expression from free text (each term is quoted → no syntax injection). */
function fts_query(string $q): string
{
    $terms = preg_split('/[\s,،]+/u', mb_substr($q, 0, 100), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $terms = array_slice($terms, 0, 8);
    return implode(' ', array_map(static fn($t) => '"' . str_replace('"', '""', $t) . '"*', $terms));
}

/** Fold the spelling differences people type between Kurdish, Arabic and keyboards (ك/ک, ي/ی, ة/ە, أ/ا …). */
function fold_text(string $s): string
{
    $s = mb_strtolower(trim($s));
    return strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ك' => 'ک', 'ي' => 'ی', 'ى' => 'ی', 'ة' => 'ه', 'ە' => 'ه', "\u{200C}" => '', 'ـ' => '']);
}

/**
 * Words people type that mean a filter, in Kurdish, Arabic and English: "villa erbil", "شوقە بۆ کرێ لە سلێمانی",
 * "فيلا للبيع". Returns [folded word => [filter, value]]; cities map to their id.
 */
function search_vocabulary(): array
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $v = [];
    $add = static function (string $word, string $k, string|int $val) use (&$v): void {
        $w = fold_text($word);
        if ($w !== '') {
            $v[$w] = [$k, $val];
            if (str_starts_with($w, 'ال') && mb_strlen($w) > 4) {
                $v[mb_substr($w, 2)] = [$k, $val];        // Arabic "the": الفيلا = فيلا
            } else {
                $v['ال' . $w] ??= [$k, $val];
            }
        }
    };
    foreach (['ckb', 'ar', 'en'] as $l) {
        $strings = require __DIR__ . "/lang/{$l}.php";
        foreach (PROPERTY_TYPES as $tp) {
            if (isset($strings['type_' . $tp]) && !str_contains($strings['type_' . $tp], ' ')) {
                $add($strings['type_' . $tp], 'type', $tp);
            }
        }
    }
    $more = [
        'type' => [
            'house' => ['houses', 'home', 'homes', 'بیت', 'بيوت', 'منزل', 'خانووبەرە'],
            'apartment' => ['apartments', 'flat', 'flats', 'شقق', 'شوقەکان', 'شوقه'],
            'villa' => ['villas', 'فلل', 'ڤیلا', 'ڤێلاکان'],
            'land' => ['lands', 'plot', 'plots', 'أراضي', 'اراضي', 'قطعة', 'زەویەکان'],
            'shop' => ['shops', 'store', 'stores', 'محلات', 'دووکان', 'دوکانەکان'],
            'office' => ['offices', 'مكاتب', 'ئۆفیسەکان'],
            'building' => ['buildings', 'عمارة', 'بناية', 'باڵەخانەکان'],
        ],
        'purpose' => [
            'sale' => ['sale', 'buy', 'sell', 'selling', 'فرۆشتن', 'فرۆش', 'کڕین', 'بیع', 'للبيع', 'شراء'],
            'rent' => ['rent', 'rental', 'lease', 'کرێ', 'بەکرێ', 'کرێی', 'ایجار', 'إيجار', 'للإيجار', 'للايجار'],
        ],
    ];
    foreach ($more as $k => $vals) {
        foreach ($vals as $val => $words) {
            foreach ($words as $w) {
                $add($w, $k, $val);
            }
        }
    }
    $aliases = ['erbil' => ['arbil', 'irbil', 'hawler', 'hewler', 'hewlêr', 'هەولیر'], 'sulaymaniyah' => ['sulaimani', 'sulaimaniya', 'sulaymaniya', 'slemani', 'slimani', 'suli', 'سلیمانی'],
                'duhok' => ['dohuk', 'dahuk', 'دهوک'], 'halabja' => ['helebce', 'halabcha'], 'kirkuk' => ['kerkuk']];
    foreach (cities() as $c) {
        foreach ([$c['name_ku'], $c['name_ar'], $c['name_en'], $c['slug']] as $name) {
            if ($name !== '' && !str_contains(trim($name), ' ')) {
                $add($name, 'place', (int) $c['id']);
            }
        }
        foreach ($aliases[$c['slug']] ?? [] as $a) {
            $add($a, 'place', (int) $c['id']);
        }
    }
    return $v;
}

/** Pull filters out of typed words; the words that aren't filters stay as the text search. */
function smart_query(string $q): array
{
    $out = ['type' => '', 'purpose' => '', 'place' => null, 'rest' => $q];
    $voc = search_vocabulary();
    $skip = ['for', 'in', 'at', 'the', 'a', 'بۆ', 'لە', 'له', 'في', 'فی', 'ب', 'من'];
    $rest = [];
    $found = false;
    foreach (preg_split('/[\s,،]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
        $w = fold_text($word);
        if (isset($voc[$w]) && ($voc[$w][0] === 'place' ? $out['place'] === null : $out[$voc[$w][0]] === '')) {
            [$k, $val] = $voc[$w];
            $out[$k] = $val;
            $found = true;
        } else {
            $rest[] = $word;
        }
    }
    if ($found) {
        $out['rest'] = implode(' ', array_filter($rest, static fn($w) => !in_array(fold_text($w), $skip, true)));
    }
    return $out;
}

/**
 * Parse + whitelist search filters from the query string.
 */
function search_filters(array $src): array
{
    $f = [
        'q'         => mb_substr(trim((string) ($src['q'] ?? '')), 0, 100),
        'purpose'   => in_array($src['purpose'] ?? '', PROPERTY_PURPOSES, true) ? $src['purpose'] : '',
        'type'      => in_array($src['type'] ?? '', PROPERTY_TYPES, true) ? $src['type'] : '',
        'city'      => input_int('city', null, $src),
        'town'      => input_int('town', null, $src),
        'min_price' => input_int('min_price', null, $src),
        'max_price' => input_int('max_price', null, $src),
        'cur'       => in_array($src['cur'] ?? '', CURRENCIES, true) ? $src['cur'] : '',
        'min_area'  => input_int('min_area', null, $src),
        'beds'      => input_int('beds', null, $src),
        'baths'     => input_int('baths', null, $src),
        'furnished' => !empty($src['furnished']) ? 1 : null,
        'deed'      => in_array($src['deed'] ?? '', DEED_TYPES, true) ? $src['deed'] : '',
        'office'    => input_int('office', null, $src),
        'district'  => input_int('district', null, $src),
        'sort'      => in_array($src['sort'] ?? '', ['newest', 'nearest', 'price_asc', 'price_desc', 'area_desc', 'popular'], true) ? $src['sort'] : 'newest',
        'near'      => '',
        'r'         => null,
    ];
    // Places come in two steps: a main city (which covers its towns) and, optionally, one place inside it —
    // the city itself or one of its towns. Old links that put a town in "city" mean just that town.
    // Typed words that mean a filter become that filter: "villa erbil" = type villa in Erbil (and its towns).
    if ($f['q'] !== '') {
        $sq = smart_query($f['q']);
        $f['type'] = $f['type'] ?: $sq['type'];
        $f['purpose'] = $f['purpose'] ?: $sq['purpose'];
        if ($sq['place'] !== null && empty($src['city']) && empty($src['town']) && empty($src['place'])) {
            $pl = city_by_id($sq['place']);
            $pl && $pl['parent_id'] === null ? $f['city'] = (int) $pl['id'] : $f['town'] = (int) $sq['place'];
        }
        $f['q'] = $sq['rest'];
    }
    if (preg_match('/^([ct])(\d{1,9})$/', (string) ($src['place'] ?? ''), $m)) {      // the one-list picker
        $m[1] === 'c' ? $f['city'] = (int) $m[2] : $f['town'] = (int) $m[2];
    }
    $city = city_by_id($f['city']);
    $town = city_by_id($f['town']);
    if ($city && $city['parent_id'] !== null && !$town) {
        $town = $city;
    }
    if ($town) {
        $main = city_main((int) $town['id']);
        $f['city'] = (int) $main['id'];
        $f['town'] = (int) $town['id'];
    } else {
        $f['city'] = $city ? (int) $city['id'] : null;
        $f['town'] = null;
    }
    // Location ("near=lat,lng" + radius r in km) — rounded to ~100 m, never stored by search itself
    if (($pt = parse_near($src['near'] ?? null)) !== null) {
        $f['near'] = near_string($pt[0], $pt[1]);
        $r = input_int('r', 5, $src) ?? 5;
        $f['r'] = in_array($r, NEAR_RADII, true) ? $r : 5;
        if (!isset($src['sort']) || $src['sort'] === '') {
            $f['sort'] = 'nearest';
        }
    } elseif ($f['sort'] === 'nearest') {
        $f['sort'] = 'newest';
    }
    // A price range with no currency named: dollars for sale, dinar for rent (how prices are given here).
    $f['cur'] = $f['cur'] ?: ($f['purpose'] === 'rent' ? 'IQD' : 'USD');
    return $f;
}

function search_where(array $f): array
{
    $where = ["p.status = 'published'"];
    $args = [];

    if ($f['q'] !== '' && ($m = fts_query($f['q'])) !== '') {
        $where[] = 'p.id IN (SELECT rowid FROM properties_fts WHERE properties_fts MATCH ?)';
        $args[] = $m;
    }
    if (!empty($f['town'])) {
        $where[] = 'p.city_id = ?';
        $args[] = $f['town'];
    } elseif (!empty($f['city'])) {
        $scope = city_scope((int) $f['city']);              // a main city includes its towns
        $where[] = 'p.city_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')';
        array_push($args, ...$scope);
    }
    foreach (['purpose' => 'p.purpose = ?', 'type' => 'p.type = ?', 'district' => 'p.district_id = ?'] as $k => $sql) {
        if (!empty($f[$k])) {
            $where[] = $sql;
            $args[] = $f[$k];
        }
    }
    // No exchange rate: a price range is in one currency and only matches listings priced in it.
    if ($f['min_price'] !== null || $f['max_price'] !== null) { $where[] = 'p.currency = ?'; $args[] = $f['cur']; }
    if ($f['min_price'] !== null) { $where[] = 'p.price >= ?'; $args[] = $f['min_price']; }
    if ($f['max_price'] !== null) { $where[] = 'p.price <= ?'; $args[] = $f['max_price']; }
    if ($f['deed'] !== '')        { $where[] = 'p.deed = ?';       $args[] = $f['deed']; }
    if ($f['office'] !== null)    { $where[] = 'p.user_id = (SELECT user_id FROM offices WHERE id = ?)'; $args[] = $f['office']; }
    if ($f['min_area']  !== null) { $where[] = 'p.area >= ?';      $args[] = $f['min_area']; }
    if ($f['beds']      !== null) { $where[] = 'p.bedrooms >= ?';  $args[] = $f['beds']; }
    if ($f['baths']     !== null) { $where[] = 'p.bathrooms >= ?'; $args[] = $f['baths']; }
    if ($f['furnished'])          { $where[] = 'p.furnished = 1'; }
    if ($f['near'] !== '' && ($pt = parse_near($f['near'])) !== null) {
        [$gw, $ga] = geo_sql($pt[0], $pt[1], (float) $f['r']);
        $where[] = $gw;
        array_push($args, ...$ga);
    }
    return [implode(' AND ', $where), $args];
}

/** @return array{0:string,1:array} ORDER BY sql + its bound args */
function search_order(array $f): array
{
    if ($f['sort'] === 'nearest' && ($pt = parse_near($f['near'])) !== null) {
        [, , $go, $goa] = geo_sql($pt[0], $pt[1], (float) $f['r']);
        return [$go, $goa];
    }
    if (in_array($f['sort'], ['price_asc', 'price_desc'], true)) {
        // The searched currency first, in price order; listings in the other currency after them, also in order.
        return ['(p.currency = ?) DESC, p.price ' . ($f['sort'] === 'price_asc' ? 'ASC' : 'DESC'), [$f['cur']]];
    }
    return [match ($f['sort']) {
        'area_desc'  => 'p.area DESC',
        'popular'    => 'p.views DESC',
        default      => 'p.is_featured DESC, p.created_at DESC',
    }, []];
}

function search_properties(array $f, int $page, int $perPage): array
{
    [$w, $args] = search_where($f);
    [$order, $orderArgs] = search_order($f);
    $cnt = db()->prepare("SELECT COUNT(*) FROM properties p WHERE $w");
    $cnt->execute($args);
    $pg = paginate((int) $cnt->fetchColumn(), $perPage, $page);

    // Deferred join: sort + page on the bare table (index-friendly, cheap columns), then build full cards for this page only.
    $ids = db()->prepare("SELECT p.id FROM properties p WHERE $w ORDER BY $order, p.id DESC LIMIT ? OFFSET ?");
    $ids->execute([...$args, ...$orderArgs, $pg['per_page'], $pg['offset']]);
    $rows = properties_by_ids($ids->fetchAll(PDO::FETCH_COLUMN));
    if (($pt = parse_near($f['near'])) !== null) {
        $rows = with_distances($rows, $pt[0], $pt[1]);
    }
    return [$rows, $pg];
}

/** Lightweight rows for the map view (only listings with coordinates). */
function map_properties(array $f, int $limit = 500): array
{
    [$w, $args] = search_where($f);
    $stmt = db()->prepare("SELECT p.id, p.title, p.price, p.currency, p.purpose, p.rent_period, p.type, p.lat, p.lng, p.bedrooms, p.area,
            (SELECT thumb FROM property_images i WHERE i.property_id = p.id ORDER BY sort_order, id LIMIT 1) AS cover_thumb
        FROM properties p WHERE $w AND p.lat IS NOT NULL AND p.lng IS NOT NULL ORDER BY p.is_featured DESC, p.created_at DESC LIMIT ?");
    $stmt->execute([...$args, $limit]);
    $rows = $stmt->fetchAll();
    if (($pt = parse_near($f['near'])) !== null) {
        $rows = with_distances($rows, $pt[0], $pt[1]);
    }
    return $rows;
}


/** Full card rows for the given ids, in the same order (one query). */
function properties_by_ids(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $stmt = db()->prepare(PROPERTY_SELECT . ' WHERE p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $stmt->execute($ids);
    $byId = [];
    foreach ($stmt->fetchAll() as $r) {
        $byId[(int) $r['id']] = $r;
    }
    $out = [];
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

function find_property(int $id): ?array
{
    $stmt = db()->prepare(PROPERTY_SELECT . ' WHERE p.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function property_images(int $propertyId): array
{
    $stmt = db()->prepare('SELECT * FROM property_images WHERE property_id = ? ORDER BY sort_order, id');
    $stmt->execute([$propertyId]);
    return $stmt->fetchAll();
}

function latest_properties(int $limit, bool $featuredOnly = false): array
{
    $sql = PROPERTY_SELECT . " WHERE p.status = 'published'" . ($featuredOnly ? ' AND p.is_featured = 1' : '')
        . ' ORDER BY p.created_at DESC, p.id DESC LIMIT ?';
    $stmt = db()->prepare($sql);
    $stmt->execute([$limit]);
    return $stmt->fetchAll();
}

function similar_properties(array $p, int $limit = 4): array
{
    $stmt = db()->prepare(PROPERTY_SELECT . " WHERE p.status = 'published' AND p.id != ? AND p.purpose = ? AND (p.type = ? OR p.city_id IS ?)
        ORDER BY (p.type = ?) + (p.city_id IS ?) DESC, (p.currency = ?) DESC, ABS(p.price - ?) ASC LIMIT ?");
    $stmt->execute([$p['id'], $p['purpose'], $p['type'], $p['city_id'], $p['type'], $p['city_id'], $p['currency'], $p['price'], $limit]);
    return $stmt->fetchAll();
}

function can_manage_property(array $p, ?array $user): bool
{
    return $user && ($user['role'] === 'admin' || (int) $p['user_id'] === (int) $user['id']);
}

function can_view_property(array $p, ?array $user): bool
{
    return in_array($p['status'], ['published', 'sold'], true) || can_manage_property($p, $user);
}

/**
 * Validate the listing form. Returns [data, errors].
 */
function validate_property_input(array $in): array
{
    $e = [];
    $d = [];

    $d['title'] = trim((string) ($in['title'] ?? ''));
    $len = mb_strlen($d['title']);
    if ($len < 5 || $len > 150) {
        $e['title'] = t('v_title');
    }
    $d['description'] = trim((string) ($in['description'] ?? ''));
    if (mb_strlen($d['description']) > 5000) {
        $e['description'] = t('v_description');
    }
    $d['purpose'] = (string) ($in['purpose'] ?? '');
    if (!in_array($d['purpose'], PROPERTY_PURPOSES, true)) {
        $e['purpose'] = t('v_required');
    }
    $d['type'] = (string) ($in['type'] ?? '');
    if (!in_array($d['type'], PROPERTY_TYPES, true)) {
        $e['type'] = t('v_required');
    }
    $d['rent_period'] = null;
    if ($d['purpose'] === 'rent') {
        $d['rent_period'] = in_array($in['rent_period'] ?? '', RENT_PERIODS, true) ? $in['rent_period'] : 'yearly';
    }

    $cityIds = array_map(static fn($c) => (int) $c['id'], cities());
    $d['city_id'] = input_int('city_id', null, $in);
    if (!in_array($d['city_id'], $cityIds, true)) {
        $e['city_id'] = t('v_required');
    }
    $d['district'] = mb_substr(trim((string) ($in['district'] ?? '')), 0, 100);
    $d['address']  = mb_substr(trim((string) ($in['address'] ?? '')), 0, 200);

    $d['currency'] = in_array($in['currency'] ?? '', CURRENCIES, true) ? $in['currency'] : 'USD';
    $d['price'] = input_int('price', null, $in);
    if ($d['price'] === null || $d['price'] < 0 || $d['price'] > 1_000_000_000_000) {
        $e['price'] = t('v_price');
    }
    $d['deed'] = in_array($in['deed'] ?? '', DEED_TYPES, true) ? $in['deed'] : null;
    $d['project'] = mb_substr(trim((string) ($in['project'] ?? '')), 0, 100);
    $area = convert_arabic_digits((string) ($in['area'] ?? ''));
    $d['area'] = is_numeric($area) ? (float) $area : -1;
    if ($d['area'] <= 0 || $d['area'] > 10_000_000) {
        $e['area'] = t('v_area');
    }

    foreach (['bedrooms' => 50, 'bathrooms' => 50] as $k => $max) {
        $d[$k] = input_int($k, 0, $in) ?? 0;
        if ($d[$k] < 0 || $d[$k] > $max) {
            $e[$k] = t('v_range', ['min' => 0, 'max' => $max]);
        }
    }
    $d['floor'] = input_int('floor', null, $in);
    if ($d['floor'] !== null && ($d['floor'] < -5 || $d['floor'] > 200)) {
        $e['floor'] = t('v_range', ['min' => -5, 'max' => 200]);
    }
    $d['year_built'] = input_int('year_built', null, $in);
    if ($d['year_built'] !== null && ($d['year_built'] < 1900 || $d['year_built'] > (int) date('Y') + 5)) {
        $e['year_built'] = t('v_range', ['min' => 1900, 'max' => (int) date('Y') + 5]);
    }
    $d['furnished'] = !empty($in['furnished']) ? 1 : 0;

    $features = is_array($in['features'] ?? null) ? $in['features'] : [];
    $d['features'] = json_encode(array_values(array_intersect(PROPERTY_FEATURES, $features)));

    foreach (['lat' => 90, 'lng' => 180] as $k => $lim) {
        $v = trim((string) ($in[$k] ?? ''));
        $d[$k] = null;
        if ($v !== '') {
            if (!is_numeric($v) || abs((float) $v) > $lim) {
                $e[$k] = t('v_coord');
            } else {
                $d[$k] = round((float) $v, 6);
            }
        }
    }
    return [$d, $e];
}

/**
 * Attach uploaded images to a property. Returns list of error messages (per file).
 */
function attach_uploaded_images(int $propertyId, array $files): array
{
    $errors = [];
    $stmt = db()->prepare('SELECT COUNT(*), COALESCE(MAX(sort_order), -1) FROM property_images WHERE property_id = ?');
    $stmt->execute([$propertyId]);
    [$count, $maxSort] = $stmt->fetch(PDO::FETCH_NUM);
    $remaining = config('max_images') - (int) $count;

    $ins = db()->prepare('INSERT INTO property_images (property_id, filename, thumb, width, height, sort_order, phash, color) VALUES (?,?,?,?,?,?,?,?)');
    $watermark = watermark_for_property($propertyId);
    $added = 0;
    foreach ($files as $file) {
        $name = mb_substr(basename((string) ($file['name'] ?? '')), 0, 60);
        if ($remaining <= 0) {
            $errors[] = t('img_limit', ['n' => config('max_images')]);
            break;
        }
        try {
            $img = process_image_upload($file, $watermark);
            $ins->execute([$propertyId, $img['filename'], $img['thumb'], $img['width'], $img['height'], ++$maxSort, $img['phash'], $img['color']]);
            $remaining--;
            $added++;
        } catch (ImageUploadException $ex) {
            $errors[] = $name . ': ' . $ex->getMessage();
        }
    }
    if ($added) {
        detect_duplicates($propertyId);
    }
    return $errors;
}

/** Office logo of the listing owner, or the site icon, used as photo watermark. */
function watermark_for_property(int $propertyId): string
{
    $stmt = db()->prepare('SELECT o.logo FROM properties p JOIN offices o ON o.user_id = p.user_id WHERE p.id = ?');
    $stmt->execute([$propertyId]);
    $logo = (string) $stmt->fetchColumn();
    if ($logo !== '' && preg_match('/^[a-f0-9]{32}\.webp$/', $logo) && is_file(config('upload_dir') . '/' . $logo)) {
        return config('upload_dir') . '/' . $logo;
    }
    return dirname(__DIR__) . '/assets/img/icon-192.png';
}

/**
 * Flag listings that look like copies of another one:
 *  - any photo within Hamming distance ≤ 4 of a photo on a different listing, or
 *  - same purpose/type with near-identical coordinates (≈30 m) and price within 5 %.
 */
function detect_duplicates(int $propertyId): int
{
    $pdo = db();
    $mine = $pdo->prepare('SELECT phash FROM property_images WHERE property_id = ? AND phash IS NOT NULL');
    $mine->execute([$propertyId]);
    $hashes = $mine->fetchAll(PDO::FETCH_COLUMN);
    $found = [];
    if ($hashes) {
        $others = $pdo->prepare("SELECT i.property_id, i.phash FROM property_images i JOIN properties p ON p.id = i.property_id
            WHERE i.property_id != ? AND i.phash IS NOT NULL AND p.status != 'rejected'");
        $others->execute([$propertyId]);
        foreach ($others as $row) {
            foreach ($hashes as $h) {
                $d = hash_distance($h, $row['phash']);
                if ($d <= 4 && (!isset($found[$row['property_id']]) || $d < $found[$row['property_id']][1])) {
                    $found[(int) $row['property_id']] = ['photo', $d];
                }
            }
        }
    }
    $p = $pdo->prepare('SELECT * FROM properties WHERE id = ?');
    $p->execute([$propertyId]);
    $p = $p->fetch();
    if ($p && $p['lat'] !== null) {
        $near = $pdo->prepare("SELECT id FROM properties WHERE id != ? AND status != 'rejected' AND purpose = ? AND type = ?
            AND ABS(lat - ?) < 0.0003 AND ABS(lng - ?) < 0.0003 AND currency = ? AND ABS(price - ?) <= MAX(1, ? * 0.05)");
        $near->execute([$propertyId, $p['purpose'], $p['type'], $p['lat'], $p['lng'], $p['currency'], $p['price'], $p['price']]);
        foreach ($near->fetchAll(PDO::FETCH_COLUMN) as $oid) {
            $found[(int) $oid] ??= ['location', 0];
        }
    }
    $ins = $pdo->prepare('INSERT OR IGNORE INTO duplicate_flags (property_id, other_id, reason, distance) VALUES (?,?,?,?)');
    foreach ($found as $oid => [$reason, $d]) {
        $ins->execute([$propertyId, $oid, $reason, $d]);
    }
    return count($found);
}

function property_videos(int $propertyId): array
{
    $stmt = db()->prepare('SELECT * FROM property_videos WHERE property_id = ? ORDER BY id');
    $stmt->execute([$propertyId]);
    return $stmt->fetchAll();
}

/** @return string[] error messages */
function attach_uploaded_videos(int $propertyId, array $files): array
{
    $errors = [];
    $stmt = db()->prepare('SELECT COUNT(*) FROM property_videos WHERE property_id = ?');
    $stmt->execute([$propertyId]);
    $remaining = (int) config('max_videos') - (int) $stmt->fetchColumn();
    $ins = db()->prepare('INSERT INTO property_videos (property_id, filename, mime, size) VALUES (?,?,?,?)');
    foreach ($files as $file) {
        $name = mb_substr(basename((string) ($file['name'] ?? '')), 0, 60);
        if ($remaining <= 0) {
            $errors[] = t('video_limit', ['n' => config('max_videos')]);
            break;
        }
        try {
            $v = process_video_upload($file);
            $ins->execute([$propertyId, $v['filename'], $v['mime'], $v['size']]);
            $remaining--;
        } catch (ImageUploadException $ex) {
            $errors[] = $name . ': ' . $ex->getMessage();
        }
    }
    return $errors;
}

function delete_property(int $id): void
{
    foreach (property_videos($id) as $v) {
        delete_video_file($v);
    }
    $imgs = property_images($id);
    db()->prepare('DELETE FROM properties WHERE id = ?')->execute([$id]);
    foreach ($imgs as $img) {
        delete_image_files($img);
    }
}

/** Neighbourhoods of one city (or all, keyed by city id) — small lists, read once per request. */
function districts_by_city(): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (db()->query('SELECT * FROM districts ORDER BY name_en') as $d) {
            $all[(int) $d['city_id']][] = $d;
        }
    }
    return $all;
}

/** The district row whose name (in any language, any letter case) matches what the office typed, or null. */
function match_district(?int $cityId, string $typed): ?array
{
    $t = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $typed)));
    if (!$cityId || $t === '') {
        return null;
    }
    foreach (districts_by_city()[$cityId] ?? [] as $d) {
        foreach (['name_ku', 'name_ar', 'name_en'] as $k) {
            if (mb_strtolower(trim($d[$k])) === $t) {
                return $d;
            }
        }
    }
    return null;
}

/** Neighbourhood as the visitor reads it: the listed name in their language, else what the office typed. */
function district_label(array $p): string
{
    if (!empty($p['district_en'])) {
        return (string) match (lang()) { 'ckb' => $p['district_ku'] ?: $p['district_en'], 'ar' => $p['district_ar'] ?: $p['district_en'], default => $p['district_en'] };
    }
    return (string) ($p['district'] ?? '');
}

function district_name(array $d): string
{
    return (string) match (lang()) { 'ckb' => $d['name_ku'] ?: $d['name_en'], 'ar' => $d['name_ar'] ?: $d['name_en'], default => $d['name_en'] };
}

/** {cityId: [[id, name], …]} in the visitor's language — feeds the neighbourhood pickers. */
function districts_json(): string
{
    $out = [];
    foreach (districts_by_city() as $cid => $list) {
        foreach ($list as $d) {
            $out[$cid][] = [(int) $d['id'], district_name($d)];
        }
        usort($out[$cid], static fn($a, $b) => strcmp($a[1], $b[1]));
    }
    return json_encode((object) $out, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}
