<?php

// Az SQL/cache admin napló (admin.db-log.*, admin.cache-log.*) szövegei.

return [
    'db_logs_desc' => 'SQL-lekérdezések, hidratálások és futási idők nyomon követése.',
    'cache_logs_desc' => 'A belső cache-műveletek (találat, hiány, ürítés) vizsgálata.',
    'view_logs' => 'Napló megnyitása',
    'timestamp' => 'Időbélyeg',
    'method' => 'Metódus',
    'uri' => 'Cél URI',
    'action' => 'Művelet-réteg',
    'duration' => 'Időtartam',
    'queries_count' => 'Lekérdezések száma',
    'connections' => 'Kapcsolatok',
    'clear_all' => 'Összes törlése',
    'clear_all_confirm' => 'Véglegesen törlöd ennek a naplónak az összes bejegyzését? Ez nem vonható vissza, ÉS a másik, ugyanezt a tárolót használó naplót is kiüríti (a DB lekérdezés napló és a Cache napló ugyanazokat a rekordokat mutatja).',
    'cleared' => ':count bejegyzés törölve.',
    'cache_count' => 'Cache-műveletek száma',
    'details' => 'Részletes profil-adatok',
    'bindings' => 'Paraméterek',
    'operation' => 'Művelet',
    'key' => 'Cache kulcs',
    'tags' => 'Kapcsolódó címkék',
    'back' => 'Vissza a listához',
    'empty' => 'Még nincs naplózott kérés-nyomkövetés.',
];
