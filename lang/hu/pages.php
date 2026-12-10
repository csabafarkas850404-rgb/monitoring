<?php

return [

    // Bejelentkezett kezdőoldal (/home): első lépések, amíg a usernek nincs monitorja.
    'home_page' => [
        'greeting' => 'Szia, :name!',
        'lead' => 'Kezdjük az első figyelt weboldaladdal: néhány kattintás, és szólunk, ha leáll.',
        'first_title' => 'Add meg az első weboldalad',
        'first_text' => 'Írd be a címét, és az első ellenőrzés azonnal lefut. A riasztást a fiókod e-mail-címére küldjük.',
        'first_cta' => 'Első monitor létrehozása',
        'next_title' => 'További lépések',
        'done' => 'Kész',
        'step_channel_title' => 'További riasztási csatorna',
        'step_channel_text' => 'Telegram, Slack, Discord, webhook vagy egy kolléga e-mail-címe, hogy a riasztás ne maradjon észrevétlen.',
        'step_channel_cta' => 'Csatornák',
        'step_status_title' => 'Publikus státuszoldal',
        'step_status_text' => 'Egy oldal az ügyfeleidnek, ahol látják, működik-e a szolgáltatásod.',
        'step_status_cta' => 'Státuszoldalak',
        'step_billing_title' => 'Számlázási adatok',
        'step_billing_text' => 'Magánszemélyként vagy cégként (adószámmal): ezek kerülnek a számlákra.',
        'step_billing_cta' => 'Számlázási adatok',
        'tile_profile' => 'A neved és a profilképed.',
        'tile_account' => 'Fiókbeállítások, adatexport, fiók törlése.',
        'tile_subscription' => 'A csomagod és a fizetés.',
        'tile_support' => 'Hibabejelentés és segítség.',
    ],

    // Nyitóoldal: a lorem ipsum helyőrzők, a valódi bemutatkozó szöveg váltja őket.
    'welcome' => [
        'title' => 'Tudd meg elsőként, ha leáll a weboldalad',
        'lead' => 'Weboldalak és API-k figyelése egy helyen: elérhetőség, SSL- és domain-lejárat, SEO, akadálymentesség és törött linkek, azonnali riasztással és publikus státuszoldallal az ügyfeleidnek.',
        'about_title' => 'Több, mint egy uptime-figyelő',
        'about_text_1' => 'Nem csak azt nézzük, hogy az oldal válaszol-e. Rendszeres auditot futtatunk SEO-ra, akadálymentességre, biztonsági fejlécekre és törött linkekre, és egy 0-100-as egészségi pontszámban foglaljuk össze, hol tart az oldalad.',
        'about_text_2' => 'Ügynökségeknek is készült: egyetlen irányítópulton látod az összes ügyfeled weboldalát (hány egészséges, hány figyelmeztetéssel), és egy publikus státuszoldalon tájékoztathatod az ügyfeleidet, mielőtt ők kérdeznének.',
        'feature_1_title' => 'Azonnali riasztás',
        'feature_1_text' => 'E-mail, Telegram, Slack, Discord vagy webhook: két egymást követő hibás mérés után szólunk, és amikor újra működik, azt is jelezzük.',
        'feature_2_title' => 'Lejáratok időben',
        'feature_2_text' => 'Az SSL-tanúsítvány és a domain lejárata előtt 30, 14, 7 és 1 nappal figyelmeztetünk, így nem lepődsz meg egy lejárt tanúsítványon.',
        'feature_3_title' => 'Státuszoldal az ügyfeleknek',
        'feature_3_text' => 'Publikus (vagy jelszóval védett) oldal 90 napos uptime-sávokkal és az incidensek idejével, belső részletek nélkül.',
        'cta_title' => 'Próbáld ki ingyen: két monitor, regisztráció után azonnal.',
        'cta_home' => 'Tovább a főoldalra',
    ],

];
