<?php

return [

    'title' => 'Profil',
    'page_description' => 'Deine Basisangaben (Name, Kontotyp, Firma, Verwendungszweck, Zeitzone) und dein Profilbild.',
    'nav_label' => 'Mein Profil',

    'avatar_title' => 'Profilbild',
    'avatar_dropzone_hint' => 'Ziehen Sie ein Bild hierher oder klicken Sie, um eines auszuwählen',
    'avatar_zoom_label' => 'Zoom',
    'avatar_save_button' => 'Speichern',
    'avatar_cancel_button' => 'Abbrechen',
    'avatar_upload_error' => 'Das Bild konnte nicht hochgeladen werden. Bitte versuchen Sie es erneut.',
    'avatar_throttled' => 'Zu viele Versuche. Versuche es in :time erneut.',
    'avatar_saved' => 'Gespeichert',
    'avatar_remove_button' => 'Profilbild entfernen',
    'avatar_remove_confirm' => 'Möchtest du dein Profilbild wirklich entfernen? Stattdessen wird der Anfangsbuchstabe deines Namens angezeigt.',
    'avatar_removed' => 'Dein Profilbild wurde entfernt.',

    'name_label' => 'Name',
    'account_type_label' => 'Kontotyp',
    'account_type_individual' => 'Privatperson',
    'account_type_company' => 'Unternehmen',
    'company_name_label' => 'Firmenname',
    'website_label' => 'Webseite',
    'website_company_label' => 'Webseite des Unternehmens',
    'website_hint' => 'Vollständige Adresse, z. B. https://beispiel.de',
    'company_size_label' => 'Unternehmensgröße',
    'job_title_label' => 'Position',
    'use_case_label' => 'Verwendungszweck',
    'timezone_label' => 'Zeitzone',
    'timezone_hint' => 'Zeitangaben (Ausfälle, Benachrichtigungen, Prüfungen) werden in dieser Zeitzone angezeigt. Vorausgewählt ist der Systemstandard (:default). Die Monatsgrenzen des Monatsberichts richten sich nach der Systemzeitzone.',
    'not_specified' => '– Nicht angegeben –',

    'company_size' => [
        '1' => 'Nur ich',
        '2_10' => '2–10 Personen',
        '11_50' => '11–50 Personen',
        '51_200' => '51–200 Personen',
        '201_plus' => 'Über 200 Personen',
    ],

    'use_case' => [
        'own_websites' => 'Eigene Webseiten',
        'client_websites' => 'Webseiten von Kunden',
        'saas_product' => 'SaaS-Produkt',
        'ecommerce' => 'Onlineshop',
        'other' => 'Sonstiges',
    ],

    'save_button' => 'Speichern',
    'profile_updated' => 'Ihr Profil wurde aktualisiert.',
    'monthly_report_label' => 'Monatsbericht per E-Mail erhalten',
    'monthly_report_hint' => 'Die Zusammenfassung des Monatsberichts für die Agentur-Pakete (Premium, Platinum), am 1. jedes Monats. Ausgeschaltet bleibt der Bericht auf der Website verfügbar.',
];
