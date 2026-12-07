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
    'errors' => [
        'timeout' => 'Időtúllépés: a szerver nem válaszolt időben.',
        'dns_failure' => 'A domain nem oldható fel (DNS-hiba).',
        'connection_refused' => 'A szerver elutasította a kapcsolatot.',
        'ssl_error' => 'SSL/TLS-hiba: a tanúsítvány érvénytelen, vagy a biztonságos kapcsolat nem hozható létre.',
        'connection_failed' => 'Nem sikerült kapcsolódni a szerverhez.',
        'unexpected_status' => 'Váratlan HTTP-státuszkód: :detail.',
        'keyword_not_found' => 'A várt kulcsszó nem található az oldalon.',
        'unsafe_target' => 'A cél nem figyelhető (belső vagy tiltott cím).',
        'response_too_large' => 'A válasz mérete túl nagy.',
        'too_many_redirects' => 'Túl sok átirányítás.',
        'dns_unresolvable' => 'A domainhez nem tartozik A vagy AAAA rekord.',
        'unknown' => 'Ismeretlen hiba.',
    ],
    'alerts' => [
        'greeting' => 'Szia :name!',
        'action' => 'Monitor megnyitása',
        'down' => [
            'subject' => ':monitor nem elérhető',
            'heading' => 'Leállás észlelve',
            'intro' => 'A(z) :monitor (:target) nem érhető el.',
            'cause' => 'Ok: :cause',
            'since' => 'A leállás kezdete: :time',
        ],
        'recovered' => [
            'subject' => ':monitor újra elérhető',
            'heading' => 'Újra elérhető',
            'intro' => 'A(z) :monitor (:target) újra elérhető.',
            'duration' => 'A leállás időtartama: :duration.',
        ],
        'ssl' => [
            'subject' => 'Az SSL-tanúsítvány :days napon belül lejár: :monitor',
            'heading' => 'Lejáró SSL-tanúsítvány',
            'intro' => 'A(z) :monitor (:target) SSL-tanúsítványa :days nap múlva lejár (:date).',
            'outro' => 'Újítsd meg időben, különben a böngészők figyelmeztetést mutatnak a látogatóknak.',
        ],
        'domain' => [
            'subject' => 'A domain :days napon belül lejár: :monitor',
            'heading' => 'Lejáró domain',
            'intro' => 'A(z) :monitor (:target) domainje :days nap múlva lejár (:date).',
            'outro' => 'Újítsd meg a domaint a regisztrátornál, különben az oldal elérhetetlenné válhat.',
        ],
    ],
];
