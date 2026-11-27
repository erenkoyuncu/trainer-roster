<?php

/**
 * Ders duzenleme ekrani.
 * Erisim LessonController::requireManageable() ile korunur.
 *
 * @var array  $lesson
 * @var string $csrf
 * @var array  $currentUser
 * @var array  $trainers
 * @var array  $errors
 * @var array  $old
 */

$action = '/lessons/' . (int) $lesson['id'];
?>
<div class="page">
    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e($lesson['title']) ?></span>
            <?= lesson_status_badge($lesson['status']) ?>
        </div>
    </div>

    <?php require base_path('resources/views/lessons/form.php'); ?>
</div>
