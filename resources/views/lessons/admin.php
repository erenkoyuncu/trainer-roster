<?php

/**
 * Admin ders listesi — tum dersler, filtreli tablo.
 *
 * @var array       $lessons
 * @var array       $filters
 * @var array       $trainers
 * @var string|null $success
 * @var string|null $error
 */
?>
<div class="page">
    <?php if ($success): ?>
        <div class="alert alert--success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="toolbar">
        <a class="button-link" href="<?= e(url('/lessons/create')) ?>"><?= e(t('Yeni Ders')) ?></a>
        <a class="button-link button-link--ghost" href="<?= e(url('/admin/users')) ?>"><?= e(t('Kullanıcılar')) ?></a>
    </div>

    <form method="get" action="<?= e(url('/lessons')) ?>" class="card filters">
        <div class="filters__row">
            <label class="field">
                <span class="field__label"><?= e(t('Eğitmen')) ?></span>
                <select name="trainer_id">
                    <option value=""><?= e(t('Tümü')) ?></option>
                    <?php foreach ($trainers as $trainer): ?>
                        <option value="<?= e((string) $trainer['id']) ?>"
                            <?= $filters['trainer_id'] === (string) $trainer['id'] ? 'selected' : '' ?>>
                            <?= e($trainer['first_name'] . ' ' . $trainer['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Tip')) ?></span>
                <select name="lesson_type">
                    <option value=""><?= e(t('Tümü')) ?></option>
                    <?php foreach (['group' => t('Grup'), 'private' => t('Özel')] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $filters['lesson_type'] === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="filters__row">
            <label class="field">
                <span class="field__label"><?= e(t('Durum')) ?></span>
                <select name="status">
                    <option value=""><?= e(t('Tümü')) ?></option>
                    <?php foreach (['active' => t('Aktif'), 'cancelled' => t('İptal'), 'completed' => t('Tamamlandı')] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span class="field__label"><?= e(t('Tarih')) ?></span>
                <input type="date" name="date" value="<?= e($filters['date']) ?>">
            </label>
        </div>

        <button type="submit"><?= e(t('Filtrele')) ?></button>
    </form>

    <?php if (!$lessons): ?>
        <div class="card card--empty">
            <span class="empty__icon"><?= svg_icon('dumbbell', 20) ?></span>
            <p class="muted"><?= e(t('Bu filtrelerle eşleşen ders bulunamadı.')) ?></p>
        </div>
    <?php else: ?>
        <p class="muted"><?= e((string) count($lessons)) ?> <?= e(t('ders listeleniyor.')) ?></p>

        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col"><?= e(t('Ders')) ?></th>
                        <th scope="col"><?= e(t('Tip')) ?></th>
                        <th scope="col"><?= e(t('Eğitmen')) ?></th>
                        <th scope="col">Tarih / Saat</th>
                        <th scope="col"><?= e(t('Kapasite')) ?></th>
                        <th scope="col"><?= e(t('Durum')) ?></th>
                        <th scope="col"><?= e(t('İşlem')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lessons as $lesson): ?>
                        <tr>
                            <td><?= e($lesson['title']) ?></td>
                            <td><?= lesson_type_badge($lesson['lesson_type']) ?></td>
                            <td><?= e($lesson['trainer_first_name'] . ' ' . $lesson['trainer_last_name']) ?></td>
                            <td><?= e(lesson_time_range($lesson)) ?></td>
                            <td><?= e(lesson_capacity_label($lesson)) ?></td>
                            <td><?= lesson_status_badge($lesson['status']) ?></td>
                            <td><a href="<?= e(url('/lessons/' . (int) $lesson['id'])) ?>"><?= e(t('Detay')) ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
