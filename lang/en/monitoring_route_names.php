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
    'status-pages.index' => 'on the status pages list',
    'status-pages.create' => 'on the new status page form',
    'status-pages.store' => 'while creating a status page',
    'status-pages.edit' => 'on the edit status page page',
    'status-pages.update' => 'while saving a status page',
    'status-pages.destroy' => 'while deleting a status page',
    'status-page.show' => 'on the public status page',
    'status-page.unlock' => 'while unlocking a status page',
    'tools.show' => 'on a free audit tool page',
    'tools.run' => 'while running a free audit tool',
    'groups.index' => 'on the client groups list',
    'groups.destroy' => 'when deleting a client group',
    'reports.show' => 'on the monthly report page',
    'referrals.capture' => 'when opening an invite link',
    'referrals.index' => 'on the referrals page',
    'bot.show' => 'on the bot page',
    'bot.ips' => 'when fetching the outbound IP list',
    'health.monitoring' => 'on the monitoring health endpoint',
    'reports.pdf' => 'when downloading the report PDF',
    'report-shares.store' => 'when creating a report share',
    'report-shares.destroy' => 'when revoking a report share',
    'shared-reports.show' => 'when opening a shared report',
    'shared-reports.pdf' => 'when downloading the shared report PDF',
    'seo.sitemap' => 'while fetching the sitemap',
    'seo.robots' => 'while fetching robots.txt',
];
