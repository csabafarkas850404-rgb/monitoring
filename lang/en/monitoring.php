<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Enter a valid http:// or https:// address.',
            'scheme' => 'Only http:// and https:// addresses can be monitored.',
            'port' => 'This port is not allowed (80, 443, 8080 and 8443 can be used).',
            'private' => 'Internal or private network addresses cannot be monitored.',
        ],
    ],
];
