<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Saisis une adresse http:// ou https:// valide.',
            'scheme' => 'Seules les adresses http:// et https:// peuvent être surveillées.',
            'port' => 'Ce port n\'est pas autorisé (80, 443, 8080 et 8443 sont possibles).',
            'private' => 'Les adresses de réseau interne ou privé ne peuvent pas être surveillées.',
        ],
    ],
];
