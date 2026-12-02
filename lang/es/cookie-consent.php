<?php

return [
    'title' => 'Configuración de cookies',
    'description' => 'Utilizamos cookies para operar el sitio y mejorar su experiencia. Elija qué categorías opcionales desea permitir.',
    'accept' => 'Guardar configuración',
    'close' => 'Cerrar',
    'save_failed' => 'No se pudieron guardar los ajustes. Inténtalo de nuevo.',
    'accept_all' => 'Aceptar todo',
    'reject_all' => 'Rechazar todo',
    'details_show' => 'Detalles',
    'details_hide' => 'Ocultar detalles',
    'required_hint' => 'Esta categoría es obligatoria y no se puede desactivar.',
    'table_caption' => 'Cookies utilizadas para :group',
    'table_header' => [
        'name' => 'Nombre',
        'domain' => 'Dominio',
        'objective' => 'Finalidad',
        'expiry' => 'Caducidad',
    ],
    'validation' => [
        'invalid_group' => 'El grupo de cookies seleccionado no es válido.',
    ],
    'groups' => [
        'required' => [
            'title' => 'Cookies necesarias',
            'description' => 'Estas cookies son necesarias para que el sitio funcione correctamente y no se pueden desactivar.',
            'table_rows' => [
                [
                    'name' => config('session.cookie'),
                    'domain' => config('app.url'),
                    'objective' => 'Almacena los datos del usuario y la información relacionada con sus solicitudes.',
                    'expiry' => 'SESIÓN',
                ],
                [
                    'name' => 'XSRF-TOKEN',
                    'domain' => config('app.url'),
                    'objective' => 'Se utiliza para almacenar el token CSRF actual. (Un token CSRF ayuda a proteger la aplicación contra la falsificación de solicitudes entre sitios.)',
                    'expiry' => 'SESIÓN',
                ],
                [
                    'name' => config('cookie-consent.cookie.name'),
                    'domain' => config('app.url'),
                    'objective' => 'Almacena la declaración de consentimiento de cookies aceptada por el usuario.',
                    'expiry' => '1 año',
                ],
                [
                    'name' => 'app_locale',
                    'domain' => config('app.url'),
                    'objective' => 'Guarda el idioma elegido (o detectado por el navegador).',
                    'expiry' => '1 año',
                ],
                [
                    'name' => 'remember_web_*',
                    'domain' => config('app.url'),
                    'objective' => 'Guarda el inicio de sesión «Recuérdame» (solo si se marca al iniciar sesión).',
                    'expiry' => '400 días',
                ],
            ],
        ],
        'analytics' => [
            'title' => 'Cookies analíticas',
            'description' => 'Estas cookies nos ayudan a entender cómo los visitantes usan el sitio.',
            'table_rows' => [
                [
                    'name' => '_ga',
                    'domain' => 'Google LLC',
                    'objective' => 'Genera estadísticas sobre cómo se utiliza el sitio web.',
                    'expiry' => '2 años',
                ],
                [
                    'name' => '_gid',
                    'domain' => 'Google LLC',
                    'objective' => 'Genera estadísticas sobre cómo se utiliza el sitio web.',
                    'expiry' => 'SESIÓN',
                ],
                [
                    'name' => '_gat',
                    'domain' => 'Google LLC',
                    'objective' => 'Utilizado por Google Analytics para limitar la tasa de solicitudes.',
                    'expiry' => 'SESIÓN',
                ],
                [
                    'name' => '_ga_<ID>',
                    'domain' => 'Google LLC',
                    'objective' => 'Almacena el estado de la sesión (Google Analytics 4).',
                    'expiry' => '2 años',
                ],
            ],
        ],
        'marketing' => [
            'title' => 'Cookies de marketing',
            'description' => 'Estas cookies dan soporte a la publicidad y a la medición de campañas.',
            'table_rows' => [],
        ],
    ],
];
