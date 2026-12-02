<?php

return [
    'title' => 'Verificación en dos pasos',
    'intro' => 'Las cuentas de administrador necesitan una segunda verificación para iniciar sesión.',
    'required' => 'Se requiere la verificación en dos pasos.',
    'methods' => [
        'email' => 'Código por correo',
        'totp' => 'Google Authenticator',
    ],
    'email_instructions' => 'Enviaremos un código de un solo uso a :email.',
    'email_code_instructions' => 'Introduce el código de 6 dígitos que has recibido por correo.',
    'totp_instructions' => 'Introduce el código de 6 dígitos que muestra Google Authenticator (u otra aplicación de autenticación).',
    'send_email' => 'Enviar código por correo',
    'resend_email' => 'Enviar un código nuevo',
    'email_sent' => 'Hemos enviado el código a :email.',
    'resend_wait' => 'Podrás solicitar un código nuevo dentro de :seconds segundos.',
    'code_label' => 'Código',
    'verify' => 'Verificar',
    'invalid_code' => 'Código incorrecto o caducado.',
    'locked' => 'Demasiados intentos fallidos. Vuelve a intentarlo dentro de :minutes minutos.',
    'logout' => 'Cerrar sesión',

    'totp_title' => 'Google Authenticator',
    'totp_setup_intro' => 'Con una aplicación de autenticación no tienes que esperar a un correo para iniciar sesión, y funciona incluso si el correo no está disponible.',
    'totp_step_install' => 'Instala Google Authenticator (u otra aplicación TOTP, p. ej. Microsoft Authenticator, 1Password) en tu teléfono.',
    'totp_step_scan' => 'Escanea el código QR de abajo o introduce la clave manualmente.',
    'totp_step_confirm' => 'Introduce el código de 6 dígitos que aparece en la aplicación para confirmar la configuración.',
    'totp_manual_key' => 'Clave para introducirla manualmente:',
    'totp_enable' => 'Confirmar configuración',
    'totp_enabled' => 'Google Authenticator se ha configurado.',
    'totp_active' => 'Configurado',
    'totp_active_intro' => 'Al iniciar sesión puedes verificarte con el código de la aplicación de autenticación.',
    'totp_disable' => 'Desactivar',
    'totp_disable_confirm' => '¿Seguro que quieres desactivarlo? Después tendrás que iniciar sesión con el código por correo.',
    'totp_disabled' => 'Google Authenticator se ha desactivado.',

    'account_card_title' => 'Verificación en dos pasos',
    'account_card_text' => 'Tu cuenta de administrador necesita una segunda verificación al iniciar sesión. Configura aquí Google Authenticator.',
    'account_card_link' => 'Ajustes',

    'email' => [
        'subject' => 'Código de inicio de sesión',
        'greeting' => '¡Hola, :name!',
        'intro' => 'Introduce este código para terminar de iniciar sesión:',
        'expires' => 'El código es válido durante :minutes minutos y solo se puede usar una vez.',
        'outro' => 'Si no has sido tú quien ha intentado iniciar sesión, cambia tu contraseña y avisa a los demás administradores.',
    ],
];
