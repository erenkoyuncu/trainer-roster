<?php

/**
 * Kredi defteri — APPEND-ONLY gorunum. Duzenleme/silme aksiyonu YOKTUR.
 *
 * @var array $member
 * @var array $summary
 * @var array $transactions
 */
?>
<div class="page">
    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e($member['first_name'] . ' ' . $member['last_name']) ?></span>
            <span class="chip"><?= e(t('Kalan:')) ?> <?= e((string) (int) $summary['remaining']) ?></span>
        </div>
    </div>

    <section class="section" aria-labelledby="credit-history-title">
        <div class="section__head">
            <h2 class="section__title" id="credit-history-title"><?= e(t('Kredi Hareketleri')) ?></h2>
            <span class="muted"><?= e((string) count($transactions)) ?></span>
        </div>

        <?php if (!$transactions): ?>
            <div class="card card--empty">
                <span class="empty__icon"><?= svg_icon('note', 20) ?></span>
                <p class="muted"><?= e(t('Henüz kredi hareketi bulunmuyor.')) ?></p>
            </div>
        <?php else: ?>
            <div class="list">
                <?php foreach ($transactions as $tx): ?>
                    <div class="credit-row">
                        <?= credit_amount_label((int) $tx['amount']) ?>

                        <span class="credit-row__body">
                            <span class="credit-row__title">
                                <?php if (!empty($tx['lesson_title'])): ?>
                                    <?= e($tx['lesson_title']) ?>
                                <?php else: ?>
                                    <?= e(credit_type_label($tx['transaction_type'])) ?>
                                <?php endif; ?>
                            </span>
                            <span class="credit-row__meta">
                                <?= e(local_datetime($tx['created_at'])) ?>
                                &middot; <?= e(credit_type_label($tx['transaction_type'])) ?>
                                <?php if (!empty($tx['package_size'])): ?>
                                    &middot; <?= e((string) (int) $tx['package_size']) ?>'lik paket
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($tx['description'])): ?>
                                <span class="credit-row__meta"><?= e($tx['description']) ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
