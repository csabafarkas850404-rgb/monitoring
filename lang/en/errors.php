<?php

// Hibaoldalak (resources/views/errors/*.blade.php).
return [
    'home' => 'Home',
    'back' => 'Go back',
    'reload' => 'Reload',

    '403' => [
        'title' => 'You do not have access',
        'text' => 'You do not have access to this page. If you think this is a mistake, let us know on the Report a problem page.',
    ],
    '404' => [
        'title' => 'Page not found',
        'text' => 'The page you are looking for does not exist or has been moved. Check the address or go back to the home page.',
    ],
    '419' => [
        'title' => 'Page expired',
        'text' => 'This page was open for too long and its security token expired. Reload the page and try again.',
    ],
    '429' => [
        'title' => 'Too many attempts',
        'text' => 'You sent too many requests in a short time. Please wait a moment and try again.',
        'text_with_time' => 'You sent too many requests in a short time. Try again in :time.',
    ],
    '500' => [
        'title' => 'Something went wrong',
        'text' => 'An unexpected error occurred on our side. We are working on it, please try again later.',
    ],
    '503' => [
        'title' => 'Under maintenance',
        'text' => 'The site is temporarily unavailable. Please check back in a few minutes.',
    ],
];
