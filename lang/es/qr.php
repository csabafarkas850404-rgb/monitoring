<?php

return [

    'title' => 'Invitar con código QR',
    'confirm_question' => '¿Está seguro de que desea usar un código QR?',
    'confirm_limit_reached' => 'Ha alcanzado el límite de códigos QR de hoy; no podrá usar más hasta mañana.',
    'confirm_monthly_limit_reached' => 'Ha alcanzado el límite de códigos QR de este mes; no podrá usar más hasta el próximo mes.',
    'remaining_daily' => 'Restantes hoy: :count',
    'remaining_monthly' => 'Restantes este mes: :count',
    'remaining_monthly_unlimited' => 'Restantes este mes: ilimitado',
    'regenerate_button' => 'Generar un nuevo código QR',
    'confirm_back' => 'Volver al inicio',
    'confirm_button' => 'Sí, quiero el código QR',

    'generate_failed_unexpected' => 'Se produjo un error inesperado al generar el código QR.',
    'login_required' => 'Inicie sesión o regístrese para aceptar el código QR.',
    'accept_success' => 'Ha aceptado la invitación correctamente.',
    'accept_title' => 'Invitación QR',
    'accept_question' => ':name le ha invitado a conectar. ¿Acepta?',
    'accept_button' => 'Aceptar',
    'accept_own_code' => 'Este es su propio código QR: muéstrelo a la persona con la que quiere conectar.',
    'already_connected' => 'Ya se ha conectado con este usuario anteriormente.',
    'cannot_accept_own' => 'No puede aceptar su propia invitación.',
    'cannot_connect_user' => 'No se puede crear una conexión con este usuario.',
    'accept_failed_unexpected' => 'Se produjo un error inesperado al procesar el código QR.',

    'errors' => [
        'daily_limit_reached' => 'Ha alcanzado su límite diario de generación de códigos QR (:limit).',
        'monthly_limit_reached' => 'Ha alcanzado su límite mensual de generación de códigos QR (:limit).',
        'invalid_code' => 'El código QR no es válido, o ya ha caducado o ha sido utilizado.',
    ],

];
