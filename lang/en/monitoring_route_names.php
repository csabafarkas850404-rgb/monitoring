<?php

/*
 * A monitoring termék route-jainak oldalnevei (lásd route_names.php, amely ezt a fájlt
 * hozzáfűzi). Új, nevesített monitoring route-hoz ide kell egy sor mind a hat nyelven.
 */

return [
    'monitors.index' => 'on the monitors page',
    'monitors.create' => 'on the new monitor form',
    'monitors.store' => 'while creating a monitor',
    'monitors.show' => 'on the monitor details page',
    'monitors.edit' => 'on the edit monitor page',
    'monitors.update' => 'while saving a monitor',
    'monitors.destroy' => 'while deleting a monitor',
    'monitors.pause' => 'while pausing a monitor',
    'monitors.resume' => 'while resuming a monitor',
    'alert-channels.index' => 'on the alert channels page',
    'alert-channels.store' => 'while saving an alert channel',
    'alert-channels.destroy' => 'while deleting an alert channel',
    'alert-channels.test' => 'while testing an alert channel',
    'alert-channels.resend' => 'while resending the confirmation email',
    'alert-channels.verify' => 'while confirming an alert channel',
];
