<?php

return [

    // Bejelentkezett kezdőoldal (/home): első lépések, amíg a usernek nincs monitorja.
    'home_page' => [
        'greeting' => '¡Hola, :name!',
        'lead' => 'Empecemos con tu primer sitio web supervisado: unos clics, y te avisamos si se cae.',
        'first_title' => 'Añade tu primer sitio web',
        'first_text' => 'Escribe su dirección y la primera comprobación se ejecuta al instante. Las alertas llegan al correo de tu cuenta.',
        'first_cta' => 'Crear tu primer monitor',
        'next_title' => 'Siguientes pasos',
        'done' => 'Hecho',
        'step_channel_title' => 'Más canales de alerta',
        'step_channel_text' => 'Telegram, Slack, Discord, un webhook o el correo de un compañero, para que las alertas no pasen desapercibidas.',
        'step_channel_cta' => 'Canales',
        'step_status_title' => 'Página de estado pública',
        'step_status_text' => 'Una página para tus clientes donde ven si tu servicio funciona.',
        'step_status_cta' => 'Páginas de estado',
        'step_billing_title' => 'Datos de facturación',
        'step_billing_text' => 'Como particular o empresa (con número fiscal): figuran en tus facturas.',
        'step_billing_cta' => 'Datos de facturación',
        'tile_profile' => 'Tu nombre y tu foto de perfil.',
        'tile_account' => 'Ajustes de la cuenta, exportación de datos, eliminar la cuenta.',
        'tile_subscription' => 'Tu plan y el pago.',
        'tile_support' => 'Informar de un problema y obtener ayuda.',
    ],

    // Nyitóoldal: a lorem ipsum helyőrzők, a valódi bemutatkozó szöveg váltja őket.
    'welcome' => [
        'title' => 'Entérate el primero cuando tu sitio web se caiga',
        'lead' => 'Vigila sitios web y APIs en un solo lugar: disponibilidad, caducidad de SSL y dominio, SEO, accesibilidad y enlaces rotos, con alertas inmediatas y una página de estado pública para tus clientes.',
        'about_title' => 'Más que un monitor de disponibilidad',
        'about_text_1' => 'No solo comprobamos que tu sitio responde. Hacemos auditorías periódicas de SEO, accesibilidad, cabeceras de seguridad y enlaces rotos, y las resumimos en una puntuación de salud de 0 a 100.',
        'about_text_2' => 'Pensado también para agencias: un solo panel muestra los sitios de todos tus clientes (cuántos están sanos, cuántos tienen avisos) y una página de estado pública te permite informar a tus clientes antes de que pregunten.',
        'feature_1_title' => 'Alerta inmediata',
        'feature_1_text' => 'Correo, Telegram, Slack, Discord o webhook: avisamos tras dos comprobaciones fallidas seguidas y también cuando vuelve a funcionar.',
        'feature_2_title' => 'Caducidades a tiempo',
        'feature_2_text' => 'Te avisamos 30, 14, 7 y 1 días antes de que caduque tu certificado SSL o tu dominio, para que un certificado caducado nunca te sorprenda.',
        'feature_3_title' => 'Página de estado para clientes',
        'feature_3_text' => 'Una página pública (o protegida con contraseña) con barras de disponibilidad de 90 días y las horas de los incidentes, sin detalles internos.',
        'cta_title' => 'Pruébalo gratis: dos monitores, nada más registrarte.',
        'cta_home' => 'Ir a la página de inicio',
    ],

];
