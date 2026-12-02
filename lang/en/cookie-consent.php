<?php

return [
    'title' => 'Cookie settings',
    'description' => 'We use cookies to operate the site and improve your experience. Choose which optional categories you want to allow.',
    'accept' => 'Save settings',
    'close' => 'Close',
    'save_failed' => 'Your settings could not be saved. Please try again.',
    'accept_all' => 'Accept all',
    'reject_all' => 'Reject all',
    'details_show' => 'Details',
    'details_hide' => 'Hide details',
    'required_hint' => 'This category is required and cannot be disabled.',
    'table_caption' => 'Cookies used for :group',
    'table_header' => [
        'name' => 'Name',
        'domain' => 'Domain',
        'objective' => 'Purpose',
        'expiry' => 'Expiry',
    ],
    'validation' => [
        'invalid_group' => 'The selected cookie group is invalid.',
    ],
    'groups' => [
        'required' => [
            'title' => 'Required cookies',
            'description' => 'These cookies are necessary for the site to function correctly and cannot be disabled.',
            'table_rows' => [
                [
                    'name' => config('session.cookie'),
                    'domain' => config('app.url'),
                    'objective' => 'Stores user data and information related to their requests.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => 'XSRF-TOKEN',
                    'domain' => config('app.url'),
                    'objective' => 'Used to store the current CSRF token. (A CSRF token helps protect the application against cross-site request forgery.)',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => config('cookie-consent.cookie.name'),
                    'domain' => config('app.url'),
                    'objective' => 'Stores the user\'s accepted cookie consent declaration.',
                    'expiry' => '1 year',
                ],
                [
                    'name' => 'app_locale',
                    'domain' => config('app.url'),
                    'objective' => 'Stores the selected (or browser-detected) language.',
                    'expiry' => '1 year',
                ],
                [
                    'name' => 'remember_web_*',
                    'domain' => config('app.url'),
                    'objective' => 'Stores the "Remember me" login choice (only if ticked at login).',
                    'expiry' => '400 days',
                ],
            ],
        ],
        'analytics' => [
            'title' => 'Analytics cookies',
            'description' => 'These cookies help us understand how visitors use the site.',
            'table_rows' => [
                [
                    'name' => '_ga',
                    'domain' => 'Google LLC',
                    'objective' => 'Generates statistics about how the website is used.',
                    'expiry' => '2 years',
                ],
                [
                    'name' => '_gid',
                    'domain' => 'Google LLC',
                    'objective' => 'Generates statistics about how the website is used.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => '_gat',
                    'domain' => 'Google LLC',
                    'objective' => 'Used by Google Analytics to throttle the request rate.',
                    'expiry' => 'SESSION',
                ],
                [
                    'name' => '_ga_<ID>',
                    'domain' => 'Google LLC',
                    'objective' => 'Stores the session state (Google Analytics 4).',
                    'expiry' => '2 years',
                ],
            ],
        ],
        'marketing' => [
            'title' => 'Marketing cookies',
            'description' => 'These cookies support advertising and campaign measurement features.',
            'table_rows' => [],
        ],
    ],
];
