<?php

// Hibaoldalak (resources/views/errors/*.blade.php).
return [
    'home' => 'Főoldal',
    'back' => 'Vissza',
    'reload' => 'Újratöltés',

    '403' => [
        'title' => 'Nincs jogosultságod',
        'text' => 'Ehhez az oldalhoz nincs hozzáférésed. Ha úgy gondolod, hogy ez tévedés, jelezd nekünk a Hibabejelentés oldalon.',
    ],
    '404' => [
        'title' => 'Az oldal nem található',
        'text' => 'A keresett oldal nem létezik, vagy áthelyezték. Ellenőrizd a címet, vagy térj vissza a főoldalra.',
    ],
    '419' => [
        'title' => 'Lejárt az oldal',
        'text' => 'Az oldal túl régóta volt nyitva, ezért a biztonsági azonosítója lejárt. Töltsd újra az oldalt, és próbáld meg újra.',
    ],
    '429' => [
        'title' => 'Túl sok próbálkozás',
        'text' => 'Rövid idő alatt túl sok kérést küldtél. Kérjük, várj egy kicsit, és próbáld újra.',
        'text_with_time' => 'Rövid idő alatt túl sok kérést küldtél. Próbáld újra :time múlva.',
    ],
    '500' => [
        'title' => 'Valami hiba történt',
        'text' => 'Váratlan hiba lépett fel nálunk. Már dolgozunk rajta, kérjük, próbáld újra később.',
    ],
    '503' => [
        'title' => 'Karbantartás alatt',
        'text' => 'Az oldal ideiglenesen nem érhető el. Kérjük, nézz vissza pár perc múlva.',
    ],
];
