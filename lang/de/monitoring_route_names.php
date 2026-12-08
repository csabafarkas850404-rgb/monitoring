<?php

/*
 * A monitoring termék route-jainak oldalnevei (lásd route_names.php, amely ezt a fájlt
 * hozzáfűzi). Új, nevesített monitoring route-hoz ide kell egy sor mind a hat nyelven.
 */

return [
    'monitors.index' => 'auf der Seite „Monitore“',
    'monitors.create' => 'auf dem Formular für einen neuen Monitor',
    'monitors.store' => 'beim Erstellen eines Monitors',
    'monitors.show' => 'auf der Detailseite eines Monitors',
    'monitors.edit' => 'auf der Seite zum Bearbeiten eines Monitors',
    'monitors.update' => 'beim Speichern eines Monitors',
    'monitors.destroy' => 'beim Löschen eines Monitors',
    'monitors.pause' => 'beim Pausieren eines Monitors',
    'monitors.resume' => 'beim Fortsetzen eines Monitors',
    'alert-channels.index' => 'auf der Seite „Benachrichtigungskanäle“',
    'alert-channels.store' => 'beim Speichern eines Benachrichtigungskanals',
    'alert-channels.destroy' => 'beim Löschen eines Benachrichtigungskanals',
    'alert-channels.test' => 'beim Testen eines Benachrichtigungskanals',
    'alert-channels.resend' => 'beim erneuten Senden der Bestätigungs-E-Mail',
    'alert-channels.verify' => 'beim Bestätigen eines Benachrichtigungskanals',
    'status-pages.index' => 'auf der Liste der Statusseiten',
    'status-pages.create' => 'auf dem Formular für eine neue Statusseite',
    'status-pages.store' => 'beim Erstellen einer Statusseite',
    'status-pages.edit' => 'auf der Seite zum Bearbeiten einer Statusseite',
    'status-pages.update' => 'beim Speichern einer Statusseite',
    'status-pages.destroy' => 'beim Löschen einer Statusseite',
    'status-page.show' => 'auf der öffentlichen Statusseite',
    'status-page.unlock' => 'beim Entsperren einer Statusseite',
    'tools.show' => 'auf einer Seite der kostenlosen Audit-Tools',
    'tools.run' => 'beim Ausführen eines kostenlosen Audit-Tools',
    'groups.index' => 'in der Liste der Kundengruppen',
    'groups.destroy' => 'beim Löschen einer Kundengruppe',
    'reports.show' => 'auf der Seite des Monatsberichts',
    'referrals.capture' => 'beim Öffnen eines Einladungslinks',
    'referrals.index' => 'auf der Einladungsseite',
    'bot.show' => 'auf der Bot-Seite',
    'bot.ips' => 'beim Abruf der Liste der ausgehenden IPs',
    'health.monitoring' => 'am Health-Endpunkt des Monitorings',
    'reports.pdf' => 'beim Herunterladen des Bericht-PDFs',
    'report-shares.store' => 'beim Erstellen einer Berichtsfreigabe',
    'report-shares.destroy' => 'beim Widerrufen einer Berichtsfreigabe',
    'shared-reports.show' => 'beim Öffnen eines geteilten Berichts',
    'shared-reports.pdf' => 'beim Herunterladen des geteilten Bericht-PDFs',
    'seo.sitemap' => 'beim Abrufen der Sitemap',
    'seo.robots' => 'beim Abrufen der robots.txt',
];
