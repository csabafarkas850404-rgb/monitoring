<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Adj meg érvényes http:// vagy https:// címet.',
            'scheme' => 'Csak http:// és https:// címek figyelhetők.',
            'port' => 'Ez a port nem engedélyezett (80, 443, 8080 és 8443 használható).',
            'private' => 'Belső vagy privát hálózati címet nem lehet figyelni.',
        ],
    ],
];
