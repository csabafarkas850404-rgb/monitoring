<?php

return [
    'title' => 'Értesítések',
    'nav_label' => 'Értesítések',
    'bell_label' => 'Értesítések',
    'settings_intro' => 'Itt a harang ikonban megjelenő értesítéseidet és a böngészős push értesítést kapcsolhatod. Ezek: a monitorjaid eseményei (leállás, helyreállás, közelgő SSL- vagy domain-lejárat) és az üzemeltetőtől kapott üzenetek. A fiókhoz kapcsolódó levelek (pl. számlázás, biztonság) e-mailben érkeznek, nem ide.',
    'aside_what_title' => 'Mik ezek az értesítések?',
    'aside_what_text' => 'A harang ikonban látod őket: a monitorjaid eseményei (leállás, helyreállás, SSL- vagy domain-lejárat) és az üzemeltetői üzenetek.',
    'aside_alerts_title' => 'A monitor-riasztások máshol vannak',
    'push_unavailable' => 'A böngésződ nem támogatja a push értesítéseket, ezért itt nincs beállítható. Az értesítéseidet a fenti harang ikonban továbbra is látod.',
    'alert_channels_note' => 'A monitor-riasztások további címzettjeit és csatornáit (extra e-mail-címek, Slack, Discord, webhook) nem itt, hanem a riasztási csatornákon állíthatod be.',
    'alert_channels_link' => 'Riasztási csatornák megnyitása',
    'empty_recent' => 'Nincs új értesítésed.',
    'mark_all_read' => 'Összes megjelölése olvasottként',

    'push_title' => 'Push értesítések',
    'push_intro' => 'A monitorjaid eseményei (leállás, helyreállás, SSL- vagy domain-lejárat közeledte) és az üzemeltetői üzenetek push üzenetként is megjönnek erre az eszközre, akkor is, ha épp nincs nyitva az oldal.',
    'unread_count_failed' => 'Váratlan hiba történt az olvasatlan értesítések számának lekérdezésekor.',
    'push_not_configured' => 'A push értesítésekhez a VITE_FIREBASE_* kulcsok beállítása szükséges, ezek jelenleg nincsenek megadva.',
    'push_denied' => 'A böngésződben le vannak tiltva az értesítések ehhez az oldalhoz, ezért nem kapcsolhatók be. Engedélyezd a böngésző webhely-beállításaiban (a címsor melletti lakat ikonra kattintva), majd töltsd újra az oldalt.',
    'push_browser_hint' => 'A kikapcsolás után nem küldünk több push értesítést erre az eszközre, de a böngésző engedélye megmarad - azt teljesen a címsor melletti lakat ikonnál vonhatod vissza.',
    'push_unsupported' => 'A push értesítésekhez biztonságos (HTTPS) kapcsolat szükséges - ezt az oldalt jelenleg nem titkosított (http://) kapcsolaton éred el, ezért a böngésződ nem támogatja ezt a funkciót itt.',
    'push_switch_label' => 'Push értesítések',
    'push_enable_button' => 'Push értesítések bekapcsolása',
    'push_disable_button' => 'Push értesítések kikapcsolása',
    'push_error' => 'Nem sikerült módosítani a push értesítések állapotát. Próbáld újra.',

];
