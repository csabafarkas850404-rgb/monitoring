<?php

return [

    'title' => 'Számlázási adatok',
    'my_invoices' => 'Számláim',
    'edit_description' => 'Ezek az adatok kerülnek rá a kiállított számláidra. Fizetés csak akkor indítható sikeresen a számlázási kötelezettséggel együtt, ha itt minden kötelező mező ki van töltve.',
    'name_label' => 'Név / cégnév',
    'email_label' => 'Számlázási e-mail',
    'country_label' => 'Ország',
    'post_code_label' => 'Irányítószám',
    'city_label' => 'Város',
    'address_line_label' => 'Cím (utca, házszám)',
    'state_label' => 'Állam (US)',
    'state_placeholder' => 'Válassz államot...',
    'save_button' => 'Mentés',
    'saved' => 'A számlázási adataid elmentve.',
    'address_required_before_checkout' => 'A csomag kiválasztásához előbb add meg a számlázási adataidat - a mentés után folytatjuk a fizetést.',
    'invoice_item_unit_piece' => 'db',
    'back_to_payment' => 'Csomagok megtekintése',
    'no_invoices' => 'Még nincs egyetlen számlád sem.',
    'invoice_number_header' => 'Számlaszám',
    'view_link' => 'Megtekintés',
    'download_link' => 'Letöltés',

    'credit_note_reason_voluntary_refund' => 'Önkéntes visszatérítés - a teljes számlázási időszak összege visszautalva.',

    'credit_note_reason_statutory_withdrawal' => 'Jogszabályi elállás - a teljes befizetett összeg visszautalva.',
    'credit_note_reason_external_refund' => 'Visszatérítés - a visszautalt összeg helyesbítése.',
    'refund_credit_note_item_name' => 'Visszatérítés',

    'type_labels' => [
        'invoice' => 'Számla',
        'credit_note' => 'Sztornó',
    ],

    'status_labels' => [
        'pending' => 'Folyamatban',
        'issued' => 'Kiállítva',
        'sent' => 'Elküldve',
        'cancelled' => 'Sztornózva',
        'failed' => 'Sikertelen',
    ],

    'customer_type_label' => 'Ügyfél típusa',
    'customer_type_individual' => 'Magánszemély',
    'customer_type_company' => 'Cég',
    'name_label_individual' => 'Név',
    'name_label_company' => 'Cégnév',
    'tax_number_label' => 'Adószám / adóazonosító',
    'tax_number_help_hu' => 'Magyar adószám, pl. 12345678-1-42 (cégnek kötelező, ez kerül a számlára).',
    'tax_number_help_eu' => 'EU-s közösségi adószám országelőtaggal, pl. DE123456789. Megadva a VIES élőben ellenőrzi; érvényes adószámmal a számla ÁFA nélkül, fordított adózással készül.',
    'tax_number_help_us' => 'Amerikai EIN, pl. 12-3456789 (nem kötelező).',
    'tax_number_help_au' => 'Ausztrál ABN, 11 számjegy (nem kötelező).',
    'tax_number_help_other' => 'Adóazonosító (nem kötelező, a számlára kerül).',
    'tax_number' => [
        'required_hu' => 'Magyar cégnél az adószám megadása kötelező.',
        'invalid_hu' => 'Érvénytelen magyar adószám (formátum: 12345678-1-42, az ellenőrző számjegyet is vizsgáljuk).',
        'invalid_eu' => 'Érvénytelen közösségi adószám: az országelőtaggal együtt add meg, pl. DE123456789.',
        'invalid_us' => 'Érvénytelen EIN, a formátum 12-3456789.',
        'invalid_au' => 'Érvénytelen ABN (11 számjegy, az ellenőrző összeg nem egyezik).',
        'vies_invalid' => 'A VIES szerint ez a közösségi adószám nem érvényes.',
        'reverse_charge_notice' => 'A közösségi adószámod megerősítettük (VIES): a számláid ÁFA nélkül, fordított adózással készülnek.',
        'vies_unavailable_notice' => 'A közösségi adószámot a VIES most nem tudta megerősíteni, ezért a számla ÁFÁ-val készül. Mentsd újra az adataidat később, és újra ellenőrizzük.',
        'verified_hint' => 'A VIES megerősítette: fordított adózás.',
    ],

    'vat_revoked' => [
        'subject' => 'A közösségi adószámod már nem érvényes',
        'intro' => 'A VIES ellenőrzése szerint a(z) :number közösségi adószám már nem érvényes.',
        'consequence' => 'Ezért a fordított adózás megszűnt: a következő számláid ÁFÁ-val készülnek. Ha az adószámod érvényes, vagy újat kaptál, add meg a számlázási adataidnál, és újra megerősítjük.',
        'action' => 'Számlázási adatok',
    ],

    'errors' => [
        'invoice_creation_failed' => 'Számla létrehozása sikertelen a Billingo-nál.',
        'invoice_retrieval_failed' => 'Számla lekérdezése sikertelen a Billingo-nál.',
        'customer_creation_failed' => 'Ügyfél létrehozása sikertelen a Billingo-nál.',
        'invoice_cancellation_failed' => 'Számla sztornózása sikertelen a Billingo-nál.',
        'invoice_cancellation_document_missing' => 'A számla a Billingónál már sztornózva van, de a sztornó-dokumentuma nem található - kézi rendezés szükséges.',
        'invoice_partial_credit_note_failed' => 'Részleges helyesbítő számla kiállítása sikertelen a Billingo-nál.',
        'invoice_pdf_failed' => 'Számla PDF letöltése sikertelen a Billingo-nál.',
        'invoice_public_url_failed' => 'Számla publikus linkjének lekérdezése sikertelen a Billingo-nál.',
        'invoice_email_failed' => 'Számla e-mailes kiküldése sikertelen a Billingo-nál.',
        'cancel_unsupported_provider' => 'A jelenlegi invoice provider (:provider) nem támogatja a számla sztornózását.',
        'cancel_invalid_status' => 'Csak kiállított számla sztornózható (jelenlegi állapot: :status).',
        'cancel_already_in_progress' => 'A számla (#:id) sztornózása már folyamatban van egy másik folyamatban.',
        'partial_credit_note_unsupported_provider' => 'A jelenlegi invoice provider (:provider) nem támogatja a részleges helyesbítő számla kiállítását.',
    ],

];
