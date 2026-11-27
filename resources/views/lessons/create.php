<?php

/**
 * Yeni ders ekrani.
 *
 * @var string $csrf
 * @var array  $currentUser
 * @var array  $trainers
 * @var array  $privateMembers
 * @var array  $errors
 * @var array  $old
 */

$action = '/lessons';
$lesson = null;
?>
<div class="page">
    <?php require base_path('resources/views/lessons/form.php'); ?>
</div>
