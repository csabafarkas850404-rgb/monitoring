<?php

return [

    // Bejelentkezett kezdőoldal (/home): első lépések, amíg a usernek nincs monitorja.
    'home_page' => [
        'greeting' => 'Hallo, :name!',
        'lead' => 'Beginnen wir mit Ihrer ersten überwachten Website: ein paar Klicks, und wir melden uns, wenn sie ausfällt.',
        'first_title' => 'Fügen Sie Ihre erste Website hinzu',
        'first_text' => 'Geben Sie die Adresse ein, die erste Prüfung läuft sofort. Alarme gehen an die E-Mail-Adresse Ihres Kontos.',
        'first_cta' => 'Ersten Monitor anlegen',
        'next_title' => 'Nächste Schritte',
        'done' => 'Erledigt',
        'step_channel_title' => 'Weitere Alarmkanäle',
        'step_channel_text' => 'Telegram, Slack, Discord, ein Webhook oder die E-Mail-Adresse eines Kollegen, damit Alarme nicht untergehen.',
        'step_channel_cta' => 'Kanäle',
        'step_status_title' => 'Öffentliche Statusseite',
        'step_status_text' => 'Eine Seite für Ihre Kunden, auf der sie sehen, ob Ihr Dienst läuft.',
        'step_status_cta' => 'Statusseiten',
        'step_billing_title' => 'Rechnungsdaten',
        'step_billing_text' => 'Als Privatperson oder Unternehmen (mit Steuernummer): Diese erscheinen auf Ihren Rechnungen.',
        'step_billing_cta' => 'Rechnungsdaten',
        'tile_profile' => 'Ihr Name und Ihr Profilbild.',
        'tile_account' => 'Kontoeinstellungen, Datenexport, Konto löschen.',
        'tile_subscription' => 'Ihr Tarif und die Zahlung.',
        'tile_support' => 'Problem melden und Hilfe erhalten.',
    ],

    // Nyitóoldal: a lorem ipsum helyőrzők, a valódi bemutatkozó szöveg váltja őket.
    'welcome' => [
        'title' => 'Erfahre als Erste(r), wenn deine Website ausfällt',
        'lead' => 'Websites und APIs an einem Ort überwachen: Verfügbarkeit, SSL- und Domain-Ablauf, SEO, Barrierefreiheit und defekte Links, mit sofortigen Benachrichtigungen und einer öffentlichen Statusseite für deine Kunden.',
        'about_title' => 'Mehr als ein Uptime-Monitor',
        'about_text_1' => 'Wir prüfen nicht nur, ob deine Seite antwortet. Wir führen regelmäßig Audits zu SEO, Barrierefreiheit, Sicherheits-Headern und defekten Links durch und fassen alles in einem Gesundheitswert von 0-100 zusammen.',
        'about_text_2' => 'Auch für Agenturen gemacht: Ein Dashboard zeigt die Websites all deiner Kunden (wie viele gesund sind, wie viele Warnungen haben), und mit einer öffentlichen Statusseite informierst du deine Kunden, bevor sie fragen.',
        'feature_1_title' => 'Sofortige Benachrichtigung',
        'feature_1_text' => 'E-Mail, Telegram, Slack, Discord oder Webhook: Wir melden uns nach zwei fehlgeschlagenen Prüfungen in Folge und sagen auch Bescheid, wenn alles wieder läuft.',
        'feature_2_title' => 'Ablaufdaten rechtzeitig',
        'feature_2_text' => 'Wir warnen dich 30, 14, 7 und 1 Tage vor dem Ablauf von SSL-Zertifikat oder Domain, damit dich ein abgelaufenes Zertifikat nie überrascht.',
        'feature_3_title' => 'Statusseite für Kunden',
        'feature_3_text' => 'Eine öffentliche (oder passwortgeschützte) Seite mit 90-Tage-Uptime-Balken und Vorfallzeiten, ohne interne Details.',
        'cta_title' => 'Teste es kostenlos: zwei Monitore, direkt nach der Registrierung.',
        'cta_home' => 'Zur Startseite',
    ],

];
