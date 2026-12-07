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
    'errors' => [
        'timeout' => 'Timeout: the server did not respond in time.',
        'dns_failure' => 'The domain cannot be resolved (DNS error).',
        'connection_refused' => 'The server refused the connection.',
        'ssl_error' => 'SSL/TLS error: the certificate is invalid or the secure connection cannot be established.',
        'connection_failed' => 'Could not connect to the server.',
        'unexpected_status' => 'Unexpected HTTP status code: :detail.',
        'keyword_not_found' => 'The expected keyword was not found on the page.',
        'unsafe_target' => 'This target cannot be monitored (internal or disallowed address).',
        'response_too_large' => 'The response is too large.',
        'too_many_redirects' => 'Too many redirects.',
        'dns_unresolvable' => 'The domain has no A or AAAA record.',
        'unknown' => 'Unknown error.',
    ],
    'alerts' => [
        'greeting' => 'Hi :name!',
        'action' => 'Open monitor',
        'down' => [
            'subject' => ':monitor is down',
            'heading' => 'Downtime detected',
            'intro' => ':monitor (:target) is not reachable.',
            'cause' => 'Cause: :cause',
            'since' => 'Downtime started: :time',
        ],
        'recovered' => [
            'subject' => ':monitor is back up',
            'heading' => 'Back online',
            'intro' => ':monitor (:target) is reachable again.',
            'duration' => 'Downtime lasted: :duration.',
        ],
        'ssl' => [
            'subject' => 'SSL certificate expires in :days days: :monitor',
            'heading' => 'SSL certificate expiring',
            'intro' => 'The SSL certificate of :monitor (:target) expires in :days days (:date).',
            'outro' => 'Renew it in time, otherwise browsers will show a warning to your visitors.',
        ],
        'domain' => [
            'subject' => 'Domain expires in :days days: :monitor',
            'heading' => 'Domain expiring',
            'intro' => 'The domain of :monitor (:target) expires in :days days (:date).',
            'outro' => 'Renew the domain at your registrar, otherwise the site may become unreachable.',
        ],
    ],
];
