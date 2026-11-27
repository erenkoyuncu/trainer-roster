<?php

/**
 * Kisisel etkinlik duzenleme.
 * Erisim CalendarController::requireOwned() ile korunur.
 *
 * @var array  $event
 * @var string $csrf
 * @var array  $errors
 * @var array  $old
 */

$action = '/calendar/events/' . (int) $event['id'];
?>
<div class="page">
    <?php require base_path('resources/views/calendar/events/form.php'); ?>
</div>
