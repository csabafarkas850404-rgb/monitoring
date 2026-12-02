<?php

// Hibaoldalak (resources/views/errors/*.blade.php).
return [
    'home' => 'Accueil',
    'back' => 'Retour',
    'reload' => 'Recharger',

    '403' => [
        'title' => 'Accès refusé',
        'text' => 'Tu n\'as pas accès à cette page. Si tu penses qu\'il s\'agit d\'une erreur, signale-le-nous sur la page Signaler un problème.',
    ],
    '404' => [
        'title' => 'Page introuvable',
        'text' => 'La page recherchée n\'existe pas ou a été déplacée. Vérifie l\'adresse ou retourne à l\'accueil.',
    ],
    '419' => [
        'title' => 'Page expirée',
        'text' => 'Cette page est restée ouverte trop longtemps et son jeton de sécurité a expiré. Recharge la page et réessaie.',
    ],
    '429' => [
        'title' => 'Trop de tentatives',
        'text' => 'Tu as envoyé trop de requêtes en peu de temps. Patiente un instant puis réessaie.',
        'text_with_time' => 'Tu as envoyé trop de requêtes en peu de temps. Réessaie dans :time.',
    ],
    '500' => [
        'title' => 'Une erreur est survenue',
        'text' => 'Une erreur inattendue s\'est produite de notre côté. Nous y travaillons, réessaie plus tard.',
    ],
    '503' => [
        'title' => 'En maintenance',
        'text' => 'Le site est temporairement indisponible. Repasse dans quelques minutes.',
    ],
];
