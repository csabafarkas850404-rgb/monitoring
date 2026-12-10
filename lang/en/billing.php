<?php

return [

    'title' => 'Billing details',
    'my_invoices' => 'My invoices',
    'edit_description' => 'This information will appear on your issued invoices. Payment can only be started successfully together with the billing obligation if every required field here is filled in.',
    'name_label' => 'Name / company name',
    'email_label' => 'Billing email',
    'country_label' => 'Country',
    'post_code_label' => 'Postal code',
    'city_label' => 'City',
    'address_line_label' => 'Address (street, number)',
    'state_label' => 'State (US)',
    'state_placeholder' => 'Select a state...',
    'save_button' => 'Save',
    'saved' => 'Your billing details have been saved.',
    'address_required_before_checkout' => 'Please fill in your billing details before choosing a plan - we\'ll continue the payment once saved.',
    'invoice_item_unit_piece' => 'pcs',
    'back_to_payment' => 'View plans',
    'no_invoices' => 'You don\'t have any invoices yet.',
    'invoice_number_header' => 'Invoice number',
    'view_link' => 'View',
    'download_link' => 'Download',

    'credit_note_reason_voluntary_refund' => 'Voluntary refund - the full billing period amount has been refunded.',

    'credit_note_reason_statutory_withdrawal' => 'Statutory withdrawal - the full amount paid has been refunded.',
    'credit_note_reason_external_refund' => 'Refund - correction for the refunded amount.',
    'refund_credit_note_item_name' => 'Refund',

    'type_labels' => [
        'invoice' => 'Invoice',
        'credit_note' => 'Credit note',
    ],

    'status_labels' => [
        'pending' => 'Pending',
        'issued' => 'Issued',
        'sent' => 'Sent',
        'cancelled' => 'Cancelled',
        'failed' => 'Failed',
    ],

    'customer_type_label' => 'Customer type',
    'customer_type_individual' => 'Individual',
    'customer_type_company' => 'Company',
    'name_label_individual' => 'Name',
    'name_label_company' => 'Company name',
    'tax_number_label' => 'Tax number / tax ID',
    'tax_number_help_hu' => 'Hungarian tax number, e.g. 12345678-1-42 (required for companies; shown on the invoice).',
    'tax_number_help_eu' => 'EU VAT number with the country prefix, e.g. DE123456789. When given, VIES checks it live; with a valid number the invoice is issued without VAT under the reverse charge.',
    'tax_number_help_us' => 'US EIN, e.g. 12-3456789 (optional).',
    'tax_number_help_au' => 'Australian ABN, 11 digits (optional).',
    'tax_number_help_other' => 'Tax ID (optional, shown on the invoice).',
    'tax_number' => [
        'required_hu' => 'A tax number is required for Hungarian companies.',
        'invalid_hu' => 'Invalid Hungarian tax number (format 12345678-1-42; the check digit is verified too).',
        'invalid_eu' => 'Invalid VAT number: enter it with the country prefix, e.g. DE123456789.',
        'invalid_us' => 'Invalid EIN, the format is 12-3456789.',
        'invalid_au' => 'Invalid ABN (11 digits, the checksum does not match).',
        'vies_invalid' => 'VIES reports this VAT number as invalid.',
        'reverse_charge_notice' => 'Your VAT number was confirmed (VIES): your invoices are issued without VAT under the reverse charge.',
        'vies_unavailable_notice' => 'VIES could not confirm your VAT number right now, so invoices are issued with VAT. Save your details again later and we will re-check it.',
        'verified_hint' => 'Confirmed by VIES: reverse charge.',
    ],

    'vat_revoked' => [
        'subject' => 'Your VAT number is no longer valid',
        'intro' => 'According to the VIES check, the VAT number :number is no longer valid.',
        'consequence' => 'The reverse charge therefore no longer applies: your next invoices include VAT. If your number is valid or you have a new one, enter it in your billing details and we will confirm it again.',
        'action' => 'Billing details',
    ],

    'errors' => [
        'invoice_creation_failed' => 'Invoice creation failed at Billingo.',
        'invoice_retrieval_failed' => 'Invoice retrieval failed at Billingo.',
        'customer_creation_failed' => 'Customer creation failed at Billingo.',
        'invoice_cancellation_failed' => 'Invoice cancellation failed at Billingo.',
        'invoice_cancellation_document_missing' => 'The invoice is already cancelled at Billingo, but its cancellation document was not found - manual resolution required.',
        'invoice_partial_credit_note_failed' => 'Creating the partial credit note failed at Billingo.',
        'invoice_pdf_failed' => 'Invoice PDF download failed at Billingo.',
        'invoice_public_url_failed' => 'Fetching the invoice\'s public link failed at Billingo.',
        'invoice_email_failed' => 'Emailing the invoice failed at Billingo.',
        'cancel_unsupported_provider' => 'The current invoice provider (:provider) does not support cancelling invoices.',
        'cancel_invalid_status' => 'Only an issued invoice can be cancelled (current status: :status).',
        'cancel_already_in_progress' => 'Cancelling this invoice (#:id) is already in progress in another process.',
        'partial_credit_note_unsupported_provider' => 'The current invoice provider (:provider) does not support issuing a partial credit note.',
    ],

];
