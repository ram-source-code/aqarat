<div class="container dash-layout">
    <?= render_partial('partials/dash_nav', ['active' => $active]) ?>
    <div class="dash-main narrow">
        <h1 class="page-title"><?= e(t('admin_cities')) ?></h1>
        <section class="panel" aria-labelledby="addc-h">
            <h2 id="addc-h" class="panel-title"><?= e(t('add_city')) ?></h2>
            <form method="post" action="<?= e(url('admin/cities')) ?>" class="grid-4 align-end city-add" novalidate data-validate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="name_ku"><?= e(t('name_ku')) ?></label>
                    <input id="name_ku" name="name_ku" required maxlength="80" lang="ckb" dir="rtl">
                </div>
                <div class="field">
                    <label for="name_ar"><?= e(t('name_ar')) ?></label>
                    <input id="name_ar" name="name_ar" required maxlength="80" lang="ar" dir="rtl">
                </div>
                <div class="field">
                    <label for="name_en"><?= e(t('name_en')) ?></label>
                    <input id="name_en" name="name_en" required maxlength="80" lang="en" dir="ltr"<?= field_aria('name_en') ?>>
                    <?= field_error('name_en') ?>
                </div>
                <div class="field">
                    <label for="parent_id"><?= e(t('belongs_to')) ?></label>
                    <select id="parent_id" name="parent_id">
                        <option value=""><?= e(t('main_city_itself')) ?></option>
                        <?php foreach (main_cities() as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e(city_name($m)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div><button class="btn btn-primary" type="submit"><?= e(t('add')) ?></button></div>
            </form>
        </section>
        <div class="table-wrap" role="region" aria-label="<?= e(t('admin_cities')) ?>" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col"><?= e(t('name_ku')) ?></th><th scope="col"><?= e(t('name_ar')) ?></th><th scope="col"><?= e(t('name_en')) ?></th><th scope="col"><?= e(t('admin_listings')) ?></th><th scope="col"><span class="visually-hidden"><?= e(t('actions')) ?></span></th></tr></thead>
                <tbody>
                <?php foreach ($items as $c): ?>
                    <tr<?= $c['parent_id'] === null ? ' class="row-main"' : '' ?>>
                        <td data-label="<?= e(t('name_ku')) ?>" lang="ckb"><?= $c['parent_id'] !== null ? '<span class="town-indent" aria-hidden="true">↳</span> ' : '' ?><?= e($c['name_ku']) ?></td>
                        <td data-label="<?= e(t('name_ar')) ?>" lang="ar"><?= e($c['name_ar']) ?></td>
                        <td data-label="<?= e(t('name_en')) ?>" lang="en"><?= e($c['name_en']) ?></td>
                        <td data-label="<?= e(t('admin_listings')) ?>"><?= (int) $c['n'] ?></td>
                        <td class="row-actions">
                            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/cities/' . $c['id'] . '/districts')) ?>"><?= e(t('districts')) ?> (<?= count(districts_by_city()[(int) $c['id']] ?? []) ?>)<span class="visually-hidden">: <?= e($c['name_en']) ?></span></a>
                            <form method="post" action="<?= e(url('admin/cities/' . $c['id'] . '/delete')) ?>" data-confirm="<?= e(t('confirm_delete_city')) ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn-ghost btn-sm text-danger" type="submit"><?= e(t('delete')) ?><span class="visually-hidden">: <?= e($c['name_en']) ?></span></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
