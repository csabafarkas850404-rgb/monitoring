<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Gib eine gültige http://- oder https://-Adresse ein.',
            'scheme' => 'Es können nur http://- und https://-Adressen überwacht werden.',
            'port' => 'Dieser Port ist nicht erlaubt (erlaubt sind 80, 443, 8080 und 8443).',
            'private' => 'Interne oder private Netzwerkadressen können nicht überwacht werden.',
        ],
    ],
];
