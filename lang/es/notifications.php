<?php

return [
    'title' => 'Notificaciones',
    'nav_label' => 'Notificaciones',
    'bell_label' => 'Notificaciones',
    'settings_intro' => 'Aquí gestionas las notificaciones de la campana y las notificaciones push del navegador. Cubren los eventos de tus monitores (caída, recuperación, vencimiento próximo del SSL o del dominio) y los mensajes del operador. Los correos de la cuenta (p. ej. facturación, seguridad) llegan por correo, no aquí.',
    'aside_what_title' => '¿Qué son estas notificaciones?',
    'aside_what_text' => 'Las ves en la campana: eventos de tus monitores (caída, recuperación, vencimiento del SSL o del dominio) y mensajes del operador.',
    'aside_alerts_title' => 'Las alertas de monitores se configuran en otro sitio',
    'push_unavailable' => 'Tu navegador no admite notificaciones push, así que aquí no hay nada que configurar. Sigues viendo tus notificaciones en la campana de arriba.',
    'alert_channels_note' => 'Otros destinatarios y canales de las alertas de monitores (correos adicionales, Slack, Discord, webhooks) no se configuran aquí, sino en los canales de alerta.',
    'alert_channels_link' => 'Abrir canales de alerta',
    'empty_recent' => 'No tiene notificaciones nuevas.',
    'mark_all_read' => 'Marcar todas como leídas',

    'push_title' => 'Notificaciones push',
    'push_intro' => 'Los eventos de tus monitores (caída, recuperación, vencimiento próximo del SSL o del dominio) y los mensajes del operador también llegan como notificación push a este dispositivo, aunque el sitio no esté abierto.',
    'unread_count_failed' => 'Se produjo un error inesperado al obtener el número de notificaciones no leídas.',
    'push_not_configured' => 'Las notificaciones push requieren que las claves VITE_FIREBASE_* estén configuradas, y actualmente no lo están.',
    'push_denied' => 'Ha bloqueado las notificaciones para este sitio en su navegador; para activarlas, restablezca el permiso en la configuración del sitio de su navegador.',
    'push_browser_hint' => 'Después de desactivarlas ya no enviamos notificaciones push a este dispositivo, pero el permiso del navegador se mantiene: puedes retirarlo por completo con el icono del candado junto a la barra de direcciones.',
    'push_unsupported' => 'Las notificaciones push requieren una conexión segura (HTTPS) - actualmente está viendo esta página a través de una conexión no cifrada (http://), por lo que su navegador no admite esta función aquí.',
    'push_switch_label' => 'Notificaciones push',
    'push_enable_button' => 'Activar notificaciones push',
    'push_disable_button' => 'Desactivar notificaciones push',
    'push_error' => 'No se pudo cambiar el estado de las notificaciones push. Inténtelo de nuevo.',

];
