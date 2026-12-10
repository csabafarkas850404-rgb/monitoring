<?php

return [

    'title' => 'Rechnungsdaten',
    'my_invoices' => 'Meine Rechnungen',
    'edit_description' => 'Diese Angaben erscheinen auf Ihren ausgestellten Rechnungen. Die Zahlung kann nur zusammen mit der Rechnungspflicht erfolgreich gestartet werden, wenn hier alle erforderlichen Felder ausgefüllt sind.',
    'name_label' => 'Name / Firmenname',
    'email_label' => 'Rechnungs-E-Mail',
    'country_label' => 'Land',
    'post_code_label' => 'Postleitzahl',
    'city_label' => 'Stadt',
    'address_line_label' => 'Adresse (Straße, Hausnummer)',
    'state_label' => 'Bundesstaat (USA)',
    'state_placeholder' => 'Bundesstaat auswählen...',
    'save_button' => 'Speichern',
    'saved' => 'Ihre Rechnungsdaten wurden gespeichert.',
    'address_required_before_checkout' => 'Bitte geben Sie Ihre Rechnungsdaten ein, bevor Sie einen Tarif wählen - wir setzen die Zahlung fort, sobald diese gespeichert sind.',
    'invoice_item_unit_piece' => 'Stk.',
    'back_to_payment' => 'Tarife ansehen',
    'no_invoices' => 'Sie haben noch keine Rechnungen.',
    'invoice_number_header' => 'Rechnungsnummer',
    'view_link' => 'Ansehen',
    'download_link' => 'Herunterladen',

    'credit_note_reason_voluntary_refund' => 'Freiwillige Rückerstattung - der vollständige Betrag des Abrechnungszeitraums wurde zurückerstattet.',

    'credit_note_reason_statutory_withdrawal' => 'Gesetzlicher Widerruf - der volle gezahlte Betrag wurde erstattet.',
    'credit_note_reason_external_refund' => 'Rückerstattung - Korrektur des erstatteten Betrags.',
    'refund_credit_note_item_name' => 'Rückerstattung',

    'type_labels' => [
        'invoice' => 'Rechnung',
        'credit_note' => 'Gutschrift',
    ],

    'status_labels' => [
        'pending' => 'Ausstehend',
        'issued' => 'Ausgestellt',
        'sent' => 'Gesendet',
        'cancelled' => 'Storniert',
        'failed' => 'Fehlgeschlagen',
    ],

    'customer_type_label' => 'Kundentyp',
    'customer_type_individual' => 'Privatperson',
    'customer_type_company' => 'Unternehmen',
    'name_label_individual' => 'Name',
    'name_label_company' => 'Firmenname',
    'tax_number_label' => 'Steuernummer / Steuer-ID',
    'tax_number_help_hu' => 'Ungarische Steuernummer, z. B. 12345678-1-42 (für Unternehmen Pflicht; erscheint auf der Rechnung).',
    'tax_number_help_eu' => 'EU-USt-IdNr. mit Länderpräfix, z. B. DE123456789. Sie wird live über VIES geprüft; bei gültiger Nummer wird die Rechnung ohne MwSt. nach dem Reverse-Charge-Verfahren ausgestellt.',
    'tax_number_help_us' => 'US-EIN, z. B. 12-3456789 (optional).',
    'tax_number_help_au' => 'Australische ABN, 11 Ziffern (optional).',
    'tax_number_help_other' => 'Steuer-ID (optional, erscheint auf der Rechnung).',
    'tax_number' => [
        'required_hu' => 'Für ungarische Unternehmen ist die Steuernummer erforderlich.',
        'invalid_hu' => 'Ungültige ungarische Steuernummer (Format 12345678-1-42; die Prüfziffer wird ebenfalls geprüft).',
        'invalid_eu' => 'Ungültige USt-IdNr.: bitte mit Länderpräfix angeben, z. B. DE123456789.',
        'invalid_us' => 'Ungültige EIN, das Format ist 12-3456789.',
        'invalid_au' => 'Ungültige ABN (11 Ziffern, die Prüfsumme stimmt nicht).',
        'vies_invalid' => 'VIES meldet diese USt-IdNr. als ungültig.',
        'reverse_charge_notice' => 'Ihre USt-IdNr. wurde bestätigt (VIES): Ihre Rechnungen werden ohne MwSt. nach dem Reverse-Charge-Verfahren ausgestellt.',
        'vies_unavailable_notice' => 'VIES konnte Ihre USt-IdNr. gerade nicht bestätigen, daher werden Rechnungen mit MwSt. ausgestellt. Speichern Sie Ihre Daten später erneut, dann prüfen wir erneut.',
        'verified_hint' => 'Von VIES bestätigt: Reverse Charge.',
    ],

    'vat_revoked' => [
        'subject' => 'Ihre USt-IdNr. ist nicht mehr gültig',
        'intro' => 'Laut VIES-Prüfung ist die USt-IdNr. :number nicht mehr gültig.',
        'consequence' => 'Das Reverse-Charge-Verfahren entfällt daher: Ihre nächsten Rechnungen enthalten MwSt. Ist Ihre Nummer gültig oder haben Sie eine neue, tragen Sie sie in Ihren Rechnungsdaten ein, dann bestätigen wir sie erneut.',
        'action' => 'Rechnungsdaten',
    ],

    'errors' => [
        'invoice_creation_failed' => 'Die Rechnungserstellung bei Billingo ist fehlgeschlagen.',
        'invoice_retrieval_failed' => 'Der Rechnungsabruf bei Billingo ist fehlgeschlagen.',
        'customer_creation_failed' => 'Die Kundenerstellung bei Billingo ist fehlgeschlagen.',
        'invoice_cancellation_failed' => 'Die Stornierung der Rechnung bei Billingo ist fehlgeschlagen.',
        'invoice_cancellation_document_missing' => 'Die Rechnung ist bei Billingo bereits storniert, das Stornodokument wurde jedoch nicht gefunden - manuelle Klärung erforderlich.',
        'invoice_partial_credit_note_failed' => 'Die Erstellung der Teilgutschrift bei Billingo ist fehlgeschlagen.',
        'invoice_pdf_failed' => 'Der PDF-Download der Rechnung bei Billingo ist fehlgeschlagen.',
        'invoice_public_url_failed' => 'Das Abrufen des öffentlichen Links der Rechnung bei Billingo ist fehlgeschlagen.',
        'invoice_email_failed' => 'Der Versand der Rechnung per E-Mail bei Billingo ist fehlgeschlagen.',
        'cancel_unsupported_provider' => 'Der aktuelle Rechnungsanbieter (:provider) unterstützt das Stornieren von Rechnungen nicht.',
        'cancel_invalid_status' => 'Nur eine ausgestellte Rechnung kann storniert werden (aktueller Status: :status).',
        'cancel_already_in_progress' => 'Die Stornierung dieser Rechnung (#:id) läuft bereits in einem anderen Prozess.',
        'partial_credit_note_unsupported_provider' => 'Der aktuelle Rechnungsanbieter (:provider) unterstützt das Ausstellen einer Teilgutschrift nicht.',
    ],

];
