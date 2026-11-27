<?php

/**
 * Kisisel notu duzenle.
 *
 * Not sahipligi NoteController::requireOwned() icinde dogrulanmistir;
 * bu ekrana baskasinin notu hicbir kosulda gelmez.
 *
 * @var string $csrf
 * @var array  $note
 * @var string $today
 * @var array  $errors
 * @var array  $old
 */

$action = '/notes/' . (int) $note['id'];
?>
<div class="page">
    <?php require base_path('resources/views/notes/form.php'); ?>
</div>
