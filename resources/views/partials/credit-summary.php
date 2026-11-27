<?php

/**
 * Kredi ozet karti + (yetkiliyse) hizli aksiyonlar.
 *
 * $canManage yalniz GORUNUM kontroludur; asil yetki CreditController
 * icinde RoleMiddleware + OwnershipMiddleware ile uygulanir.
 *
 * @var array  $summary
 * @var array  $member
 * @var bool   $canManage
 * @var string $csrf
 */

$canManage = $canManage ?? false;
$level = $summary['level'];
$remaining = (int) $summary['remaining'];
$memberId = (int) $member['id'];
?>
<div class="app-card grid gap-4">
    <div class="flex items-start justify-between gap-3">
        <div class="app-metric">
            <span class="app-metric__value app-num"><?= e((string) $remaining) ?></span>
            <span class="app-metric__label"><?= e(t('kullanılabilir kredi')) ?></span>
        </div>
        <?= credit_level_badge($level, $remaining) ?>
    </div>

    <p class="text-sm text-[var(--text-faint)]">
        <?= e((string) $summary['active_packages']) ?> <?= e(t('aktif paket')) ?>
        <?php if ($summary['latest_package']): ?>
            <?= e(t('· son paket')) ?> <?= e((string) (int) $summary['latest_package']['package_size']) ?> <?= e(t('ders (')) ?><?= e(business_date_label($summary['latest_package']['started_at'])) ?>)
        <?php endif; ?>
    </p>

    <?php if ($canManage): ?>
        <div class="grid gap-2 border-t border-[var(--line)] pt-4">
            <span class="app-label"><?= e(t('Paket tanımla')) ?></span>

            <div class="flex flex-wrap gap-2">
                <?php foreach (App\Services\CreditService::PACKAGE_SIZES as $size): ?>
                    <form method="post" action="<?= e(url('/members/' . $memberId . '/packages')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="package_size" value="<?= e((string) $size) ?>">
                        <button type="submit" class="app-btn app-btn--soft app-btn--sm">
                            + <?= e((string) $size) ?> <?= e(t('ders')) ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>

            <span class="app-label mt-1"><?= e(t('Manuel düzeltme')) ?></span>

            <div class="flex flex-wrap gap-2">
                <?php foreach ([1 => t('+1 kredi'), -1 => t('−1 kredi')] as $delta => $label): ?>
                    <form method="post" action="<?= e(url('/members/' . $memberId . '/credits/adjust')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="delta" value="<?= e((string) $delta) ?>">
                        <button type="submit" class="app-btn app-btn--ghost app-btn--sm"><?= e($label) ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
