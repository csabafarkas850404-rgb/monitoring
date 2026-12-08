<?php

/*
 * A monitoring termék route-jainak oldalnevei (lásd route_names.php, amely ezt a fájlt
 * hozzáfűzi). Új, nevesített monitoring route-hoz ide kell egy sor mind a hat nyelven.
 */

return [
    'monitors.index' => 'en la página Monitores',
    'monitors.create' => 'en el formulario de nuevo monitor',
    'monitors.store' => 'al crear un monitor',
    'monitors.show' => 'en la página de detalles de un monitor',
    'monitors.edit' => 'en la página de edición de un monitor',
    'monitors.update' => 'al guardar un monitor',
    'monitors.destroy' => 'al eliminar un monitor',
    'monitors.pause' => 'al pausar un monitor',
    'monitors.resume' => 'al reanudar un monitor',
    'alert-channels.index' => 'en la página Canales de alerta',
    'alert-channels.store' => 'al guardar un canal de alerta',
    'alert-channels.destroy' => 'al eliminar un canal de alerta',
    'alert-channels.test' => 'al probar un canal de alerta',
    'alert-channels.resend' => 'al reenviar el correo de confirmación',
    'alert-channels.verify' => 'al confirmar un canal de alerta',
    'status-pages.index' => 'en la lista de páginas de estado',
    'status-pages.create' => 'en el formulario de nueva página de estado',
    'status-pages.store' => 'al crear una página de estado',
    'status-pages.edit' => 'en la página de edición de una página de estado',
    'status-pages.update' => 'al guardar una página de estado',
    'status-pages.destroy' => 'al eliminar una página de estado',
    'status-page.show' => 'en la página de estado pública',
    'status-page.unlock' => 'al desbloquear una página de estado',
    'tools.show' => 'en la página de una herramienta de auditoría gratuita',
    'tools.run' => 'al ejecutar una herramienta de auditoría gratuita',
    'groups.index' => 'en la lista de grupos de clientes',
    'groups.destroy' => 'al eliminar un grupo de clientes',
    'reports.show' => 'en la página del informe mensual',
    'referrals.capture' => 'al abrir un enlace de invitación',
    'referrals.index' => 'en la página de invitaciones',
    'bot.show' => 'en la página del bot',
    'bot.ips' => 'al obtener la lista de IP de salida',
    'health.monitoring' => 'en el endpoint de salud del monitoreo',
    'reports.pdf' => 'al descargar el PDF del informe',
    'report-shares.store' => 'al crear un enlace de informe compartido',
    'report-shares.destroy' => 'al revocar un enlace de informe compartido',
    'shared-reports.show' => 'al abrir un informe compartido',
    'shared-reports.pdf' => 'al descargar el PDF del informe compartido',
    'seo.sitemap' => 'al obtener el sitemap',
    'seo.robots' => 'al obtener el robots.txt',
];
