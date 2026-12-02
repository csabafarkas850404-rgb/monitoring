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
