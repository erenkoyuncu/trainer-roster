<?php

/**
 * Admin kullanici listesi.
 *
 * Tum kullanici kaynakli alanlar e() ile escape edilir.
 *
 * @var array       $users
 * @var array       $filters
 * @var array       $counts
 * @var string|null $success
 * @var string|null $error
 */

$roleLabels = ['admin' => t('Yönetici'), 'trainer' => t('Eğitmen'), 'member' => t('Üye')];
$statusLabels = ['active' => t('Aktif'), 'passive' => t('Pasif')];
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat">
            <span class="stat__value"><?= e((string) $counts['trainer']) ?></span>
            <span class="stat__label"><?= e(t('Aktif eğitmen')) ?></span>
        </div>
        <div class="stat">
            <span class="stat__value"><?= e((string) $counts['member']) ?></span>
            <span class="stat__label"><?= e(t('Aktif üye')) ?></span>
        </div>
    </div>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/admin/users/create')) ?>"><?= e(t('Yeni Kullanıcı')) ?></a>
        <a class="button-link button-link--ghost" href="<?= e(url('/admin/assignments')) ?>"><?= e(t('Atamalar')) ?></a>
    </div>

    <form method="get" action="<?= e(url('/admin/users')) ?>" class="card filters">
        <label class="field">
            <span class="field__label"><?= e(t('Ara')) ?></span>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="<?= e(t('Ad, e-posta veya telefon')) ?>">
        </label>

        <div class="filters__row">
            <label class="field">
                <span class="field__label"><?= e(t('Rol')) ?></span>
                <select name="role">
                    <option value=""><?= e(t('Tümü')) ?></option>
                    <?php foreach ($roleLabels as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $filters['role'] === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Durum')) ?></span>
                <select name="status">
                    <option value=""><?= e(t('Tümü')) ?></option>
                    <?php foreach ($statusLabels as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <button type="submit"><?= e(t('Filtrele')) ?></button>
    </form>

    <?php if (!$users): ?>
        <div class="card card--empty">
            <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
            <p class="muted"><?= e(t('Bu filtrelerle eşleşen kullanıcı bulunamadı.')) ?></p>
        </div>
    <?php else: ?>
        <p class="muted"><?= e((string) count($users)) ?> <?= e(t('kullanıcı listeleniyor.')) ?></p>

        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('Ad Soyad')) ?></th>
                        <th scope="col"><?= e(t('E-posta')) ?></th>
                        <th scope="col"><?= e(t('Telefon')) ?></th>
                        <th scope="col"><?= e(t('Rol')) ?></th>
                        <th scope="col"><?= e(t('Durum')) ?></th>
                        <th scope="col"><?= e(t('Oluşturulma')) ?></th>
                        <th scope="col"><?= e(t('İşlem')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                        <tr>
                            <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?></td>
                            <td><?= e($row['email']) ?></td>
                            <td><?= e($row['phone'] ?? '—') ?></td>
                            <td>
                                <span class="chip chip--brand"><?= e($roleLabels[$row['role']] ?? $row['role']) ?></span>
                            </td>
                            <td>
                                <span class="chip <?= $row['status'] === 'active' ? 'chip--success' : 'chip--warning' ?>">
                                    <?= e($statusLabels[$row['status']] ?? $row['status']) ?>
                                </span>
                            </td>
                            <td><?= e(local_datetime($row['created_at'], 'd.m.Y')) ?></td>
                            <td>
                                <a href="<?= e(url('/admin/users/' . (int) $row['id'] . '/edit')) ?>"><?= e(t('Düzenle')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
