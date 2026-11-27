<?php

/**
 * Kullanici duzenleme ekrani.
 *
 * @var array  $user   profile verisi dahil
 * @var bool   $isSelf
 * @var string $csrf
 * @var array  $errors
 * @var array  $old
 */

$action = '/admin/users/' . (int) $user['id'];
?>
<div class="page">
    <div class="card">
        <div class="row-between">
            <span class="list__title"><?= e($user['first_name'] . ' ' . $user['last_name']) ?></span>
            <span class="chip"><?= e($user['email']) ?></span>
        </div>
    </div>

    <?php require base_path('resources/views/admin/users/form.php'); ?>
</div>
