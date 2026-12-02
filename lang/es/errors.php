<?php

// Hibaoldalak (resources/views/errors/*.blade.php).
return [
    'home' => 'Inicio',
    'back' => 'Volver',
    'reload' => 'Recargar',

    '403' => [
        'title' => 'Sin acceso',
        'text' => 'No tienes acceso a esta página. Si crees que es un error, avísanos en la página Informar de un problema.',
    ],
    '404' => [
        'title' => 'Página no encontrada',
        'text' => 'La página que buscas no existe o se ha movido. Comprueba la dirección o vuelve al inicio.',
    ],
    '419' => [
        'title' => 'Página caducada',
        'text' => 'Esta página estuvo abierta demasiado tiempo y su token de seguridad caducó. Recarga la página e inténtalo de nuevo.',
    ],
    '429' => [
        'title' => 'Demasiados intentos',
        'text' => 'Has enviado demasiadas solicitudes en poco tiempo. Espera un momento e inténtalo de nuevo.',
        'text_with_time' => 'Has enviado demasiadas solicitudes en poco tiempo. Inténtalo de nuevo en :time.',
    ],
    '500' => [
        'title' => 'Algo salió mal',
        'text' => 'Se produjo un error inesperado por nuestra parte. Estamos trabajando en ello, inténtalo más tarde.',
    ],
    '503' => [
        'title' => 'En mantenimiento',
        'text' => 'El sitio no está disponible temporalmente. Vuelve a pasar en unos minutos.',
    ],
];
