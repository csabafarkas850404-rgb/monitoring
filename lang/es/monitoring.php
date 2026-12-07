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
    'errors' => [
        'timeout' => 'Tiempo de espera agotado: el servidor no respondió a tiempo.',
        'dns_failure' => 'No se puede resolver el dominio (error de DNS).',
        'connection_refused' => 'El servidor rechazó la conexión.',
        'ssl_error' => 'Error SSL/TLS: el certificado no es válido o no se puede establecer la conexión segura.',
        'connection_failed' => 'No se pudo conectar con el servidor.',
        'unexpected_status' => 'Código de estado HTTP inesperado: :detail.',
        'keyword_not_found' => 'No se encontró la palabra clave esperada en la página.',
        'unsafe_target' => 'Este destino no se puede monitorizar (dirección interna o no permitida).',
        'response_too_large' => 'La respuesta es demasiado grande.',
        'too_many_redirects' => 'Demasiadas redirecciones.',
        'dns_unresolvable' => 'El dominio no tiene registro A ni AAAA.',
        'unknown' => 'Error desconocido.',
    ],
    'alerts' => [
        'greeting' => '¡Hola :name!',
        'action' => 'Abrir monitor',
        'down' => [
            'subject' => ':monitor no está disponible',
            'heading' => 'Caída detectada',
            'intro' => ':monitor (:target) no está disponible.',
            'cause' => 'Causa: :cause',
            'since' => 'Inicio de la caída: :time',
        ],
        'recovered' => [
            'subject' => ':monitor vuelve a estar disponible',
            'heading' => 'De nuevo en línea',
            'intro' => ':monitor (:target) vuelve a estar disponible.',
            'duration' => 'Duración de la caída: :duration.',
        ],
        'ssl' => [
            'subject' => 'El certificado SSL caduca en :days días: :monitor',
            'heading' => 'Certificado SSL a punto de caducar',
            'intro' => 'El certificado SSL de :monitor (:target) caduca en :days días (:date).',
            'outro' => 'Renuévalo a tiempo; de lo contrario, los navegadores mostrarán una advertencia a tus visitantes.',
        ],
        'domain' => [
            'subject' => 'El dominio caduca en :days días: :monitor',
            'heading' => 'Dominio a punto de caducar',
            'intro' => 'El dominio de :monitor (:target) caduca en :days días (:date).',
            'outro' => 'Renueva el dominio en tu registrador; de lo contrario, el sitio podría dejar de estar disponible.',
        ],
    ],
];
