<?php
declare(strict_types=1);

/* ───────────── نوسینگەکان — real-estate offices ───────────── */

const OFFICE_SELECT = "
    SELECT o.*, c.name_ar AS city_ar, c.name_en AS city_en, c.name_ku AS city_ku,
        (SELECT COUNT(*) FROM properties p WHERE p.user_id = o.user_id AND p.status = 'published') AS listings,
        (SELECT COUNT(*) FROM office_follows f WHERE f.office_id = o.id) AS followers
    FROM offices o
    JOIN users u ON u.id = o.user_id AND u.status = 'active'
    LEFT JOIN cities c ON c.id = o.city_id
";

function find_office(int $id): ?array
{
    $stmt = db()->prepare(OFFICE_SELECT . ' WHERE o.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function office_for_user(int $userId): ?array
{
    $stmt = db()->prepare(OFFICE_SELECT . ' WHERE o.user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

function office_slug(string $name): string
{
    $slug = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($name)), '-');
    return mb_substr($slug !== '' ? $slug : 'office', 0, 60) . '-' . bin2hex(random_bytes(3));
}

function create_office(int $userId, string $name, string $phone = ''): int
{
    db()->prepare('INSERT INTO offices (user_id, name, slug, phone, whatsapp) VALUES (?,?,?,?,?)')
        ->execute([$userId, $name, office_slug($name), $phone, $phone]);
    $id = (int) db()->lastInsertId();
    if (!defined('AQARAT_SEEDING')) {
        notify_admins_new_office($id, $name);
    }
    return $id;
}

function offices_index(): void
{
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $city = input_int('city', null, $_GET);
    $where = ['o.activated_at IS NOT NULL'];
    $args = [];
    if ($q !== '') {
        $where[] = "o.name LIKE ? ESCAPE '\\'";
        $args[] = '%' . addcslashes($q, '%_\\') . '%';
    }
    if ($city) {
        $scope = city_scope((int) $city);                   // Erbil includes offices in Soran, Koya …
        $where[] = 'o.city_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')';
        array_push($args, ...$scope);
    }
    $stmt = db()->prepare(OFFICE_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY o.is_verified DESC, listings DESC, o.name LIMIT 200');
    $stmt->execute($args);
    render('offices/index', [
        'pageTitle' => t('offices') . ' — ' . app_name(),
        'items'     => $stmt->fetchAll(),
        'q'         => $q,
        'city'      => $city,
    ]);
}

function office_show(int $id): void
{
    $o = find_office($id);
    if (!$o || ($o['activated_at'] === null && !is_admin() && (int) ($o['user_id']) !== (int) (current_user()['id'] ?? 0))) {
        abort(404);                       // not public until the admin activates it
    }
    $f = search_filters($_GET);
    $f['office'] = $id;
    $page = max(1, input_int('page', 1, $_GET) ?? 1);
    [$items, $pg] = search_properties($f, $page, 12);
    render('offices/show', [
        'pageTitle' => $o['name'] . ' — ' . app_name(),
        'metaDesc'  => str_limit(preg_replace('/\s+/u', ' ', $o['about']) ?? '', 160),
        'o'         => $o,
        'items'     => $items,
        'pg'        => $pg,
        'filters'   => $f,
    ]);
}

/* ───────────── Office dashboard ───────────── */

/** Gate for adding a listing: no office → send them to set one up (any account can open an office). */
function require_poster(): array
{
    $u = require_login();
    $state = office_state($u);
    if ($state !== 'active' && $state !== 'pending') {          // waiting offices prepare listings (kept hidden until approved)
        flash('info', t($state === 'none' ? 'only_offices_post' : ($state === 'expired' ? 'office_expired_short' : 'office_pending_short')));
        redirect(url('dashboard/office'));
    }
    return $u;
}

function require_office_user(): array
{
    $u = require_login();
    if (!in_array($u['role'], ['agent', 'admin'], true)) {
        flash('info', t('office_only'));
        redirect(url('dashboard'));
    }
    if ($u['role'] !== 'admin' && !can_post_listings($u)) {     // notifying followers is part of the paid plan too
        flash('info', t(office_state($u) === 'expired' ? 'office_expired_short' : 'office_pending_short'));
        redirect(url('dashboard/office'));
    }
    return $u;
}

function dash_office(): void
{
    $u = require_login();
    $o = office_for_user((int) $u['id']);
    render('dashboard/office', [
        'pageTitle' => t('my_office') . ' — ' . app_name(),
        'o'         => $o,
        'u'         => $u,
        'state'     => office_state($u),
        'adminWa'   => admin_whatsapp(),
        'active'    => 'office',
    ]);
}

function dash_office_save(): void
{
    $u = require_login();
    $d = [
        'name'     => mb_substr(input('name'), 0, 100),
        'about'    => mb_substr(input('about'), 0, 2000),
        'phone'    => mb_substr(convert_arabic_digits(input('phone')), 0, 30),
        'whatsapp' => mb_substr(convert_arabic_digits(input('whatsapp')), 0, 30),
        'address'  => mb_substr(input('address'), 0, 200),
        'city_id'  => input_int('city_id'),
    ];
    $errors = [];
    if (mb_strlen($d['name']) < 2) {
        $errors['name'] = t('v_name');
    }
    foreach (['phone', 'whatsapp'] as $k) {
        if ($d[$k] !== '' && !valid_phone($d[$k])) {
            $errors[$k] = t('v_phone');
        }
    }
    if ($d['city_id'] !== null && !in_array($d['city_id'], array_map(static fn($c) => (int) $c['id'], cities()), true)) {
        $d['city_id'] = null;
    }
    if ($errors) {
        with_old($d, $errors);
        redirect(url('dashboard/office'));
    }

    $o = office_for_user((int) $u['id']);
    if (!$o && !office_signup_open() && $u['role'] !== 'admin') {
        abort(403);                       // offices are set up by the admin in person for now
    }
    if (!$o) {
        create_office((int) $u['id'], $d['name']);
        $o = office_for_user((int) $u['id']);
        if ($u['role'] === 'user') {      // an individual opening an office becomes an office account
            db()->prepare("UPDATE users SET role = 'agent' WHERE id = ?")->execute([$u['id']]);
        }
        if ($u['role'] === 'admin') {     // the admin's own office needs no code
            db()->prepare("UPDATE offices SET activated_at = datetime('now') WHERE id = ?")->execute([$o['id']]);
        }
    }
    db()->prepare('UPDATE offices SET name=?, about=?, phone=?, whatsapp=?, address=?, city_id=? WHERE id=?')
        ->execute([$d['name'], $d['about'], $d['phone'], $d['whatsapp'], $d['address'], $d['city_id'], $o['id']]);

    $logo = normalize_files($_FILES['logo'] ?? null)[0] ?? null;
    if ($logo) {
        try {
            $name = process_logo_upload($logo);
            db()->prepare('UPDATE offices SET logo = ? WHERE id = ?')->execute([$name, $o['id']]);
            if ($o['logo'] && preg_match('/^[a-f0-9]{32}\.webp$/', $o['logo'])) {
                @unlink(config('upload_dir') . '/' . $o['logo']);
            }
        } catch (ImageUploadException $ex) {
            flash('error', $ex->getMessage());
        }
    }
    flash('success', t('office_saved'));
    redirect(url('dashboard/office'));
}

/** The admin's WhatsApp number for "send me my code" (config admin_whatsapp, else the first admin's phone). */
function admin_whatsapp(): string
{
    $n = (string) config('admin_whatsapp', '');
    if ($n === '') {
        $n = (string) db()->query("SELECT phone FROM users WHERE role = 'admin' AND status = 'active' AND phone != '' ORDER BY id LIMIT 1")->fetchColumn();
    }
    return valid_phone($n) ? $n : '';
}

/** Push "new office waiting" to the admin's own devices (any device where the admin turned on notifications). */
function notify_admins_new_office(int $officeId, string $name): void
{
    try {
        $subs = db()->query("SELECT s.id, s.endpoint, s.p256dh, s.auth FROM push_subscriptions s
            JOIN users u ON u.id = s.user_id WHERE u.role = 'admin' AND u.status = 'active'")->fetchAll();
        if ($subs && function_exists('push_send_many') && vapid_keys()) {
            $base = absolute_base_url();
            push_send_many($subs, [
                'title' => t('new_office_push_title'),
                'body'  => t('new_office_push_body', ['office' => $name]),
                'url'   => $base . '/admin/offices',
                'icon'  => $base . '/assets/img/icon-192.png',
                'badge' => $base . '/assets/img/badge-72.png',
                'tag'   => 'office-' . $officeId,
                'dir'   => 'auto',
            ]);
        }
    } catch (Throwable $e) {
        error_log('aqarat new-office push: ' . $e->getMessage());     // never block sign-up on a push failure
    }
}

/* ───────────── Sending notifications (office → followers) ───────────── */

const OFFICE_DAILY_PUSH_LIMIT = 5;

function dash_notifications(): void
{
    $u = require_office_user();
    $o = office_for_user((int) $u['id']);
    $history = [];
    $listings = [];
    $sentToday = 0;
    if ($o) {
        $stmt = db()->prepare('SELECT * FROM notifications WHERE office_id = ? ORDER BY created_at DESC LIMIT 50');
        $stmt->execute([$o['id']]);
        $history = $stmt->fetchAll();
        $stmt = db()->prepare("SELECT id, title FROM properties WHERE user_id = ? AND status = 'published' ORDER BY created_at DESC LIMIT 100");
        $stmt->execute([$u['id']]);
        $listings = $stmt->fetchAll();
        $sentToday = office_pushes_today((int) $o['id']);
    }
    render('dashboard/notifications', [
        'pageTitle' => t('send_notification') . ' — ' . app_name(),
        'o'         => $o,
        'history'   => $history,
        'listings'  => $listings,
        'sentToday' => $sentToday,
        'limit'     => OFFICE_DAILY_PUSH_LIMIT,
        'active'    => 'notifications',
    ]);
}

function office_pushes_today(int $officeId): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE office_id = ? AND kind = 'manual' AND created_at >= datetime('now', '-1 day')");
    $stmt->execute([$officeId]);
    return (int) $stmt->fetchColumn();
}

/** Validates the compose form shared by offices and admins. Returns [title, body, relativeUrl, propertyId, errors]. */
function notification_input(?int $restrictToUserId): array
{
    $title = mb_substr(input('title'), 0, 80);
    $body = mb_substr(input('body'), 0, 240);
    $propertyId = input_int('property_id');
    $errors = [];
    if (mb_strlen($title) < 3) {
        $errors['title'] = t('v_notif_title');
    }
    if (mb_strlen($body) < 3) {
        $errors['body'] = t('v_notif_body');
    }
    $url = '/';
    if ($propertyId) {
        $p = find_property($propertyId);
        if (!$p || $p['status'] !== 'published' || ($restrictToUserId !== null && (int) $p['user_id'] !== $restrictToUserId)) {
            $errors['property_id'] = t('v_required');
            $propertyId = null;
        } else {
            $url = '/property/' . $propertyId;
        }
    }
    return [$title, $body, $url, $propertyId, $errors];
}

function dash_notification_send(): void
{
    $u = require_office_user();
    $o = office_for_user((int) $u['id']);
    if (!$o) {
        flash('error', t('create_office_first'));
        redirect(url('dashboard/office'));
    }
    if ($u['role'] !== 'admin' && office_pushes_today((int) $o['id']) >= OFFICE_DAILY_PUSH_LIMIT) {
        flash('error', t('push_limit', ['n' => OFFICE_DAILY_PUSH_LIMIT]));
        redirect(url('dashboard/notifications'));
    }
    [$title, $body, $relUrl, $propertyId, $errors] = notification_input((int) $u['id']);
    if ($errors) {
        with_old(compact('title', 'body') + ['property_id' => (string) $propertyId], $errors);
        redirect(url('dashboard/notifications'));
    }
    if (!$propertyId) {
        $relUrl = '/office/' . $o['id'];
    }
    $res = send_notification((int) $u['id'], (int) $o['id'], 'followers', $o['name'] . ': ' . $title, $body, $relUrl, $propertyId,
        $o['logo'] ? '/uploads/' . $o['logo'] : null);
    flash('success', t('push_sent', ['sent' => $res['sent'], 'total' => $res['total']]));
    redirect(url('dashboard/notifications'));
}
