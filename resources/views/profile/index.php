<?php

/**
 * Kendi profilim.
 *
 * Kimlik her zaman ProfileController/Auth uzerinden gelir, URL'den degil.
 *
 * @var array|null  $profileUser
 * @var string|null $success
 * @var string|null $error
 */

use App\Core\Auth;
use App\Core\Csrf;

$user = $profileUser ?? Auth::user();
$profile = $user['profile'] ?? [];
$role = (string) ($user['role'] ?? '');

$roleLabels = ['admin' => t('Yönetici'), 'trainer' => t('Eğitmen'), 'member' => t('Üye')];
$activityLabels = [
    'sedentary' => t('Hareketsiz'),
    'light' => t('Az hareketli'),
    'moderate' => t('Orta'),
    'active' => t('Aktif'),
    'very_active' => t('Çok aktif'),
];
$genderLabels = ['male' => t('Erkek'), 'female' => t('Kadın'), 'other' => t('Diğer')];

$initials = mb_strtoupper(
    mb_substr((string) ($user['first_name'] ?? ''), 0, 1)
    . mb_substr((string) ($user['last_name'] ?? ''), 0, 1)
);
$fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

$accountRows = [
    ['icon' => 'mail', 'label' => t('E-posta'), 'value' => $user['email'] ?? null],
    ['icon' => 'phone', 'label' => t('Telefon'), 'value' => $user['phone'] ?? null],
    ['icon' => 'gender', 'label' => t('Cinsiyet'), 'value' => $genderLabels[$user['gender'] ?? ''] ?? null],
    ['icon' => 'birth', 'label' => t('Doğum tarihi'), 'value' => !empty($user['birth_date']) ? business_date_full($user['birth_date']) : null],
];

$bio = null;
$specialization = null;
$experienceYears = null;
$memberMetrics = [];
$detailTitle = null;

if ($role === 'trainer') {
    $detailTitle = t('Eğitmen bilgileri');
    $experienceYears = isset($profile['experience_years']) && $profile['experience_years'] !== null
        ? (int) $profile['experience_years']
        : null;
    $specialization = $profile['specialization'] ?? null;
    $bio = $profile['bio'] ?? null;
} elseif ($role === 'member') {
    $detailTitle = t('Performans profili');
    $memberMetrics = [
        ['label' => t('Boy'), 'unit' => 'cm', 'value' => isset($profile['height']) && $profile['height'] !== null ? display_number($profile['height']) : '—'],
        ['label' => t('Hedef kilo'), 'unit' => 'kg', 'value' => isset($profile['target_weight']) && $profile['target_weight'] !== null ? display_number($profile['target_weight']) : '—'],
        ['label' => t('Kalori hedefi'), 'unit' => 'kcal', 'value' => isset($profile['daily_calorie_target']) && $profile['daily_calorie_target'] !== null ? (string) $profile['daily_calorie_target'] : '—'],
    ];
}

if ($role === 'member') {
    $shortcuts = [
        ['label' => t('Raporlarım'), 'path' => '/reports', 'icon' => 'chart'],
        ['label' => t('Notlarım'), 'path' => '/notes', 'icon' => 'note'],
        ['label' => t('Paketlerim'), 'path' => '/packages', 'icon' => 'wallet'],
        ['label' => t('Kredi geçmişim'), 'path' => '/credit-history', 'icon' => 'activity'],
        ['label' => t('Ders geçmişim'), 'path' => '/lesson-history', 'icon' => 'calendar'],
    ];
} elseif ($role === 'trainer') {
    $shortcuts = [
        ['label' => t('Raporlar'), 'path' => '/reports', 'icon' => 'chart'],
        ['label' => t('Notlarım'), 'path' => '/notes', 'icon' => 'note'],
        ['label' => t('Haftalık program'), 'path' => '/schedule', 'icon' => 'calendar'],
        ['label' => t('Derslerim'), 'path' => '/lessons', 'icon' => 'dumbbell'],
    ];
} else {
    $shortcuts = [
        ['label' => t('Raporlar'), 'path' => '/reports', 'icon' => 'chart'],
        ['label' => t('Notlarım'), 'path' => '/notes', 'icon' => 'note'],
        ['label' => t('Kullanıcılar'), 'path' => '/admin/users', 'icon' => 'users'],
    ];
}
?>
<div class="app-page">
    <?php if (!empty($success)): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php /* Kimlik: avatar + isim + e-posta + rol rozeti. */ ?>
    <section class="app-card flex items-center gap-4">
        <span class="app-avatar app-avatar--lg" aria-hidden="true"><?= e($initials !== '' ? $initials : 'G') ?></span>

        <div class="grid min-w-0 flex-1 gap-1">
            <h2 class="truncate text-lg font-semibold"><?= e($fullName !== '' ? $fullName : 'TrainerRoster') ?></h2>
            <p class="truncate text-sm text-[var(--text-faint)]"><?= e($user['email'] ?? '') ?></p>
            <span class="app-badge app-badge--lilac w-fit"><?= e($roleLabels[$role] ?? $role) ?></span>
        </div>
    </section>

    <div class="grid gap-2">
        <a class="app-btn app-btn--primary app-btn--block" href="<?= e(url('/profile/edit')) ?>">
            <?= svg_icon('edit', 18) ?> <?= e(t('Profili düzenle')) ?>
        </a>
        <a class="app-btn app-btn--soft app-btn--block" href="<?= e(url('/profile/password')) ?>">
            <?= svg_icon('lock', 18) ?> <?= e(t('Şifre değiştir')) ?>
        </a>
    </div>

    <section class="app-section">
        <div class="app-section__head"><h2 class="app-section__title"><?= e(t('Hesap bilgileri')) ?></h2></div>

        <div class="app-card app-card--flush app-divide">
            <?php foreach ($accountRows as $row): ?>
                <div class="app-row">
                    <span class="app-row__icon"><?= svg_icon($row['icon'], 18) ?></span>
                    <span class="app-row__body">
                        <span class="app-row__meta"><?= e($row['label']) ?></span>
                        <span class="app-row__title"><?= e($row['value'] !== null && $row['value'] !== '' ? (string) $row['value'] : '—') ?></span>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($role === 'member'): ?>
        <section class="app-section">
            <div class="app-section__head"><h2 class="app-section__title"><?= e($detailTitle) ?></h2></div>

            <div class="app-card grid gap-4">
                <div class="grid grid-cols-3 gap-3">
                    <?php foreach ($memberMetrics as $metric): ?>
                        <div class="grid gap-0.5">
                            <span class="app-num text-lg font-semibold">
                                <?= e($metric['value']) ?><span class="ml-0.5 text-xs font-medium text-[var(--text-faint)]"><?= e($metric['unit']) ?></span>
                            </span>
                            <span class="text-2xs text-[var(--text-faint)]"><?= e($metric['label']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="flex items-center justify-between gap-3 border-t border-[var(--line)] pt-3">
                    <span class="text-sm text-[var(--text-faint)]"><?= e(t('Aktivite seviyesi')) ?></span>
                    <span class="font-medium"><?= e($activityLabels[$profile['activity_level'] ?? ''] ?? '—') ?></span>
                </div>
            </div>
        </section>
    <?php elseif ($role === 'trainer'): ?>
        <section class="app-section">
            <div class="app-section__head"><h2 class="app-section__title"><?= e($detailTitle) ?></h2></div>

            <div class="app-card grid gap-4">
                <div class="grid gap-3">
                    <div class="flex items-center gap-3">
                        <span class="app-row__icon app-row__icon--mint"><?= svg_icon('kettlebell', 18) ?></span>
                        <span class="grid min-w-0 gap-0.5">
                            <span class="text-2xs text-[var(--text-faint)]"><?= e(t('Uzmanlık')) ?></span>
                            <span class="font-medium"><?= e($specialization !== null && $specialization !== '' ? $specialization : '—') ?></span>
                        </span>
                    </div>

                    <div class="flex items-center gap-3">
                        <span class="app-row__icon app-row__icon--lilac"><?= svg_icon('clock', 18) ?></span>
                        <span class="grid min-w-0 gap-0.5">
                            <span class="text-2xs text-[var(--text-faint)]"><?= e(t('Deneyim')) ?></span>
                            <span class="app-num font-medium"><?= $experienceYears !== null ? e($experienceYears . t(' yıl')) : '—' ?></span>
                        </span>
                    </div>
                </div>

                <?php if (!empty($bio)): ?>
                    <div class="grid gap-1.5 border-t border-[var(--line)] pt-3">
                        <span class="text-2xs text-[var(--text-faint)]"><?= e(t('Hakkında')) ?></span>
                        <p class="app-prose text-sm"><?= note_multiline($bio) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php require base_path('resources/views/partials/theme-picker.php'); ?>

    <section class="app-section">
        <div class="app-section__head"><h2 class="app-section__title"><?= e(t('Kısayollar')) ?></h2></div>

        <div class="app-card app-card--flush app-divide">
            <?php foreach ($shortcuts as $shortcut): ?>
                <a class="app-row app-row--link" href="<?= e(url($shortcut['path'])) ?>">
                    <span class="app-row__icon"><?= svg_icon($shortcut['icon'], 18) ?></span>
                    <span class="app-row__body"><span class="app-row__title"><?= e($shortcut['label']) ?></span></span>
                    <span class="app-chevron"><?= svg_icon('chevron-right', 18) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <form method="post" action="<?= e(url('/logout')) ?>">
        <input type="hidden" name="_csrf" value="<?= e(Csrf::token()) ?>">
        <button type="submit" class="app-btn app-btn--ghost app-btn--block">
            <?= svg_icon('logout', 18) ?> <?= e(t('Çıkış yap')) ?>
        </button>
    </form>
</div>
