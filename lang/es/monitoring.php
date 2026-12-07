<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Introduce una dirección http:// o https:// válida.',
            'scheme' => 'Solo se pueden monitorizar direcciones http:// y https://.',
            'port' => 'Este puerto no está permitido (se pueden usar 80, 443, 8080 y 8443).',
            'private' => 'No se pueden monitorizar direcciones de red interna o privada.',
        ],
    ],
];
