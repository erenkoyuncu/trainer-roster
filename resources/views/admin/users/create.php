<?php

/**
 * Yeni kullanici olusturma ekrani.
 *
 * @var string $csrf
 * @var array  $errors
 * @var array  $old
 */

$action = '/admin/users';
$user = null;
$isSelf = false;
?>
<div class="page">
    <?php require base_path('resources/views/admin/users/form.php'); ?>
</div>
