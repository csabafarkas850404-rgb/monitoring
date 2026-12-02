<?php

return [
    'title' => 'Paramètres des cookies',
    'description' => 'Nous utilisons des cookies pour faire fonctionner le site et améliorer votre expérience. Choisissez les catégories optionnelles que vous souhaitez autoriser.',
    'accept' => 'Enregistrer les paramètres',
    'close' => 'Fermer',
    'save_failed' => 'Les paramètres n\'ont pas pu être enregistrés. Veuillez réessayer.',
    'accept_all' => 'Tout accepter',
    'reject_all' => 'Tout refuser',
    'details_show' => 'Détails',
    'details_hide' => 'Masquer les détails',
    'required_hint' => 'Cette catégorie est requise et ne peut pas être désactivée.',
    'table_caption' => 'Cookies utilisés pour :group',
    'table_header' => [
        'name' => 'Nom',
        'domain' => 'Domaine',
        'objective' => 'Objectif',
        'expiry' => 'Expiration',
    ],
    'validation' => [
        'invalid_group' => 'Le groupe de cookies sélectionné est invalide.',
    ],
    'groups' => [
        'required' => [
            'title' => 'Cookies nécessaires',
            'description' => 'Ces cookies sont nécessaires au bon fonctionnement du site et ne peuvent pas être désactivés.',
            'table_rows' => [
                [
                    'name' => config('session.cookie'),
                    'domain' => config('app.url'),
                    'objective' => 'Stocke les données utilisateur et les informations liées à leurs requêtes.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => 'XSRF-TOKEN',
                    'domain' => config('app.url'),
                    'objective' => 'Utilisé pour stocker le jeton CSRF actuel. (Un jeton CSRF aide à protéger l\'application contre les attaques de type cross-site request forgery.)',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => config('cookie-consent.cookie.name'),
                    'domain' => config('app.url'),
                    'objective' => 'Stocke la déclaration de consentement aux cookies acceptée par l\'utilisateur.',
                    'expiry' => '1 an',
                ],
                [
                    'name' => 'app_locale',
                    'domain' => config('app.url'),
                    'objective' => 'Mémorise la langue choisie (ou détectée par le navigateur).',
                    'expiry' => '1 an',
                ],
                [
                    'name' => 'remember_web_*',
                    'domain' => config('app.url'),
                    'objective' => 'Mémorise la connexion « Se souvenir de moi » (uniquement si cochée à la connexion).',
                    'expiry' => '400 jours',
                ],
            ],
        ],
        'analytics' => [
            'title' => 'Cookies analytiques',
            'description' => 'Ces cookies nous aident à comprendre comment les visiteurs utilisent le site.',
            'table_rows' => [
                [
                    'name' => '_ga',
                    'domain' => 'Google LLC',
                    'objective' => 'Génère des statistiques sur l\'utilisation du site web.',
                    'expiry' => '2 ans',
                ],
                [
                    'name' => '_gid',
                    'domain' => 'Google LLC',
                    'objective' => 'Génère des statistiques sur l\'utilisation du site web.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => '_gat',
                    'domain' => 'Google LLC',
                    'objective' => 'Utilisé par Google Analytics pour limiter le taux de requêtes.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => '_ga_<ID>',
                    'domain' => 'Google LLC',
                    'objective' => 'Stocke l\'état de la session (Google Analytics 4).',
                    'expiry' => '2 ans',
                ],
            ],
        ],
        'marketing' => [
            'title' => 'Cookies marketing',
            'description' => 'Ces cookies prennent en charge la publicité et la mesure des campagnes.',
            'table_rows' => [],
        ],
    ],
];
