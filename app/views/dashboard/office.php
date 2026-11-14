<?php /** @var ?array $o */ $v = static fn(string $k) => old($k, (string) ($o[$k] ?? '')); ?>
<div class="container dash-layout">
    <?= render_partial('partials/dash_nav', ['active' => $active]) ?>
    <div class="dash-main narrow">
        <div class="section-head">
            <h1 class="page-title"><?= e($o ? t('my_office') : t('open_office')) ?></h1>
            <?php if ($o): ?><a class="btn btn-outline btn-sm" href="<?= e(url('office/' . $o['id'])) ?>"><svg aria-hidden="true"><use href="#i-eye"></use></svg><?= e(t('view_public_page')) ?></a><?php endif; ?>
        </div>
        <?php if ($o):
            $until = $o['active_until'] ? substr((string) $o['active_until'], 0, 10) : null;
            $daysLeft = $o['active_until'] ? (int) ceil((strtotime($o['active_until'] . ' UTC') - time()) / 86400) : null;
            $soon = $state === 'active' && $daysLeft !== null && $daysLeft <= 7;
            $waText = t($state === 'pending' ? 'admin_wa_message' : 'admin_wa_renew', ['office' => $o['name'], 'id' => $o['id']]);
            $waBtn = $adminWa ? '<a class="btn btn-whatsapp" href="' . e(whatsapp_url($adminWa, $waText)) . '" target="_blank" rel="noopener noreferrer"><svg aria-hidden="true"><use href="#i-whatsapp"></use></svg>' . e(t('contact_admin_whatsapp')) . '</a>' : '';
        ?>
            <?php if ($state === 'pending'):
                $ready = office_readiness($o);
                $doneN = count(array_filter($ready, static fn($r) => $r[1])); ?>
                <section class="panel stack waiting-panel" id="activate" aria-labelledby="act-h">
                    <h2 id="act-h" class="panel-title"><svg class="inline-icon" aria-hidden="true"><use href="#i-clock"></use></svg> <?= e(t('office_pending_title')) ?></h2>
                    <p><?= e(t('office_pending_desc')) ?></p>
                    <div class="ready-head">
                        <strong><?= e(t('ready_progress', ['done' => $doneN, 'total' => count($ready)])) ?></strong>
                        <progress max="<?= count($ready) ?>" value="<?= $doneN ?>" aria-label="<?= e(t('ready_progress', ['done' => $doneN, 'total' => count($ready)])) ?>"></progress>
                    </div>
                    <ul class="ready-list">
                        <?php foreach ($ready as [$key, $ok, $href, $label]): ?>
                            <li class="<?= $ok ? 'is-done' : '' ?>">
                                <svg aria-hidden="true"><use href="#i-<?= $ok ? 'check' : 'plus' ?>"></use></svg>
                                <?php if ($ok): ?><span><?= e($label) ?></span><span class="visually-hidden"> — <?= e(t('done')) ?></span>
                                <?php else: ?><a href="<?= e($href) ?>"><?= e($label) ?></a><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="muted small"><?= e(t('waiting_prepared_note', ['n' => WAITING_PREPARE_LIMIT])) ?></p>
                    <?php if ($waBtn): ?><p><?= $waBtn ?></p><?php endif; ?>
                </section>
            <?php elseif ($state !== 'active'): ?>
                <section class="panel stack" id="activate" aria-labelledby="act-h">
                    <h2 id="act-h" class="panel-title"><?= e(t('office_expired_title')) ?></h2>
                    <p><?= e(t('office_expired_desc', ['date' => (string) $until])) ?></p>
                    <?php if ($waBtn): ?><p><?= $waBtn ?></p><?php endif; ?>
                </section>
            <?php elseif ($soon): ?>
                <div class="alert alert-warning"><svg aria-hidden="true"><use href="#i-clock"></use></svg><p><?= e(t('office_ends_soon', ['n' => max(0, $daysLeft), 'date' => (string) $until])) ?></p><?= $waBtn ?></div>
            <?php elseif ($until): ?>
                <p class="muted"><svg class="inline-icon" aria-hidden="true"><use href="#i-clock"></use></svg> <?= e(t('office_active_until', ['date' => $until])) ?></p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($o): ?>
            <dl class="stat-tiles">
                <div><dt><?= e(t('followers')) ?></dt><dd><?= (int) $o['followers'] ?></dd></div>
                <div><dt><?= e(t('status_published')) ?></dt><dd><?= (int) $o['listings'] ?></dd></div>
                <div><dt><?= e(t('verified')) ?></dt><dd><svg class="stat-icon<?= $o['is_verified'] ? ' is-yes' : '' ?>" aria-hidden="true"><use href="#i-<?= $o['is_verified'] ? 'verified' : 'minus' ?>"></use></svg><span class="visually-hidden"><?= e($o['is_verified'] ? t('yes') : t('no')) ?></span></dd></div>
            </dl>
        <?php else: ?>
            <div class="alert alert-info"><svg aria-hidden="true"><use href="#i-alert"></use></svg><p><?= e(t('open_office_desc')) ?></p></div>
        <?php endif; ?>

        <?php if (!$o && !office_signup_open() && $u['role'] !== 'admin'): ?>
            <div class="alert alert-info"><svg aria-hidden="true"><use href="#i-building"></use></svg><p><?= e(t('offices_in_person')) ?></p>
                <?php if ($adminWa): ?><a class="btn btn-whatsapp btn-sm" href="<?= e(whatsapp_url($adminWa, t('office_interest_message'))) ?>" target="_blank" rel="noopener noreferrer"><svg aria-hidden="true"><use href="#i-whatsapp"></use></svg><?= e(t('contact_admin_whatsapp')) ?></a><?php endif; ?>
            </div>
        <?php else: ?>
        <form method="post" action="<?= e(url('dashboard/office')) ?>" enctype="multipart/form-data" class="panel stack" novalidate data-validate>
            <?= csrf_field() ?>
            <div class="logo-field">
                <div class="office-logo office-logo-lg">
                    <?php if (!empty($o['logo'])): ?><img src="<?= e(upload_url($o['logo'])) ?>" alt="" width="112" height="112"><?php else: ?><span aria-hidden="true"><?= e(mb_substr($o['name'] ?? $u['name'], 0, 1)) ?></span><?php endif; ?>
                </div>
                <div class="field">
                    <label for="logo"><?= e(t('office_logo')) ?></label>
                    <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp">
                    <p class="hint"><?= e(t('logo_hint')) ?></p>
                </div>
            </div>
            <div class="field">
                <label for="name"><?= e(t('office_name')) ?></label>
                <input id="name" name="name" required minlength="2" maxlength="100" value="<?= e($v('name')) ?>"<?= field_aria('name') ?>>
                <?= field_error('name') ?>
            </div>
            <div class="field">
                <label for="about"><?= e(t('office_about')) ?></label>
                <textarea id="about" name="about" rows="4" maxlength="2000"><?= e($v('about')) ?></textarea>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="phone"><?= e(t('phone')) ?></label>
                    <input id="phone" name="phone" type="tel" dir="ltr" maxlength="30" placeholder="0750 000 0000" value="<?= e($v('phone')) ?>"<?= field_aria('phone') ?>>
                    <?= field_error('phone') ?>
                </div>
                <div class="field">
                    <label for="whatsapp"><?= e(t('whatsapp')) ?></label>
                    <input id="whatsapp" name="whatsapp" type="tel" dir="ltr" maxlength="30" placeholder="0750 000 0000" value="<?= e($v('whatsapp')) ?>"<?= field_aria('whatsapp') ?>>
                    <?= field_error('whatsapp') ?>
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label for="city_id"><?= e(t('city')) ?></label>
                    <?= render_partial('partials/place_select', ['id' => 'city_id', 'name' => 'city_id', 'empty' => t('choose'), 'selected' => (string) $v('city_id')]) ?>
                </div>
                <div class="field">
                    <label for="address"><?= e(t('field_address')) ?></label>
                    <input id="address" name="address" maxlength="200" value="<?= e($v('address')) ?>">
                </div>
            </div>
            <div><button class="btn btn-primary" type="submit"><?= e(t('save_changes')) ?></button></div>
        </form>
        <?php endif; ?>
    </div>
</div>
