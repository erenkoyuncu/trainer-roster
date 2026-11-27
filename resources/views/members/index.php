<?php

/**
 * Trainer "Üyelerim" ekrani (admin icin tum aktif uyeler).
 *
 * Liste, OwnershipMiddleware ile ayni kriteri kullanir: burada gorunen her
 * uyenin detayina erisim de izinlidir.
 *
 * @var array $members
 * @var bool  $isAdmin
 */
?>
<div class="page">
    <?php if (!$members): ?>
        <div class="card card--empty">
            <span class="empty__icon"><?= svg_icon('users', 20) ?></span>
            <p class="muted">
                <?= $isAdmin
                    ? t('Sistemde aktif üye bulunmuyor.')
                    : t('Henüz size atanmış aktif üye bulunmuyor.') ?>
            </p>
            <?php if (!$isAdmin): ?>
                <p class="muted"><?= e(t('Atamalar yönetici tarafından yapılır.')) ?></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <p class="muted"><?= e((string) count($members)) ?> <?= e(t('üye')) ?></p>

        <div class="list">
            <?php foreach ($members as $member): ?>
                <?php
                $initials = mb_strtoupper(
                    mb_substr((string) $member['first_name'], 0, 1) . mb_substr((string) $member['last_name'], 0, 1)
                );
                ?>
                <a class="list__item" href="<?= e(url('/members/' . (int) $member['id'])) ?>">
                    <span class="avatar"><?= e($initials) ?></span>

                    <span class="list__body">
                        <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
                        <span class="list__meta"><?= e($member['phone'] ?: $member['email']) ?></span>

                        <span class="list__meta">
                            <?php if (!empty($member['start_date'])): ?>
                                <?= e(t('Başlangıç:')) ?> <?= e(business_date_label($member['start_date'])) ?>
                            <?php endif; ?>
                            <?php if (!empty($member['target_weight'])): ?>
                                <?= !empty($member['start_date']) ? ' &middot; ' : '' ?>
                                <?= e(t('Hedef:')) ?> <?= e(display_number($member['target_weight'])) ?> kg
                            <?php endif; ?>
                        </span>
                    </span>

                    <span class="chip chip--success"><?= e(t('Aktif')) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
