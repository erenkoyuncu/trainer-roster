<?php

/**
 * Beslenme gecmisi listesi.
 *
 * Hem uyenin kendi gecmisinde hem trainer/admin salt-okunur gorunumunde
 * kullanilir. $linkable false ise satirlar link uretmez (salt okunur).
 *
 * @var array $records
 * @var bool  $linkable
 */

$linkable = $linkable ?? false;
?>
<?php if (!$records): ?>
    <div class="card card--empty">
        <span class="empty__icon"><?= svg_icon('flame', 20) ?></span>
        <p class="muted"><?= e(t('Bu dönemde beslenme kaydı bulunmuyor.')) ?></p>
    </div>
<?php else: ?>
    <div class="list">
        <?php foreach ($records as $record): ?>
            <?php
            $target = (int) $record['calorie_target'];
            $consumed = (int) $record['calorie_consumed'];
            $percent = $target > 0 ? (int) round($consumed / $target * 100) : 0;
            $tag = $linkable ? 'a' : 'div';
            ?>
            <<?= $tag ?> class="nutrition-row"
                <?php if ($linkable): ?>href="<?= e(url('/nutrition?date=' . $record['date'])) ?>"<?php endif; ?>>
                <span class="nutrition-row__date"><?= e(business_date_label($record["date"])) ?></span>

                <span class="nutrition-row__body">
                    <span class="nutrition-row__calories">
                        <?= e((string) $consumed) ?><?= $target > 0 ? ' / ' . e((string) $target) : '' ?> kcal
                    </span>
                    <span class="nutrition-row__meta">
                        P <?= e(display_number($record['protein'])) ?> g &middot; <?= e(t('Su')) ?> <?= e((string) (int) $record['water_ml']) ?> ml
                    </span>
                </span>

                <?php if ($target > 0): ?>
                    <span class="app-badge <?= $consumed > $target ? 'app-badge--lilac' : 'app-badge--mint' ?>">
                        %<?= e((string) $percent) ?>
                    </span>
                <?php endif; ?>
            </<?= $tag ?>>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
