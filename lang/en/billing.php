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
