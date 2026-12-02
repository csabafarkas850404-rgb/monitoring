<?php

return [

    'title' => 'Datos de facturación',
    'my_invoices' => 'Mis facturas',
    'edit_description' => 'Esta información aparecerá en las facturas que se le emitan. El pago solo puede iniciarse correctamente, junto con la obligación de facturación, si todos los campos obligatorios están completos.',
    'name_label' => 'Nombre / razón social',
    'email_label' => 'Correo electrónico de facturación',
    'country_label' => 'País',
    'post_code_label' => 'Código postal',
    'city_label' => 'Ciudad',
    'address_line_label' => 'Dirección (calle, número)',
    'state_label' => 'Estado (EE. UU.)',
    'state_placeholder' => 'Seleccione un estado...',
    'save_button' => 'Guardar',
    'saved' => 'Sus datos de facturación se han guardado.',
    'address_required_before_checkout' => 'Complete sus datos de facturación antes de elegir un plan; continuaremos con el pago una vez guardados.',
    'invoice_item_unit_piece' => 'uds.',
    'back_to_payment' => 'Ver planes',
    'no_invoices' => 'Todavía no tiene ninguna factura.',
    'invoice_number_header' => 'Número de factura',
    'view_link' => 'Ver',
    'download_link' => 'Descargar',

    'credit_note_reason_voluntary_refund' => 'Reembolso voluntario: se ha reembolsado el importe completo del período de facturación.',

    'credit_note_reason_statutory_withdrawal' => 'Desistimiento legal - se ha reembolsado el importe total pagado.',
    'credit_note_reason_external_refund' => 'Reembolso - corrección del importe reembolsado.',
    'refund_credit_note_item_name' => 'Reembolso',

    'type_labels' => [
        'invoice' => 'Factura',
        'credit_note' => 'Nota de crédito',
    ],

    'status_labels' => [
        'pending' => 'Pendiente',
        'issued' => 'Emitida',
        'sent' => 'Enviada',
        'cancelled' => 'Cancelada',
        'failed' => 'Fallida',
    ],

    'errors' => [
        'invoice_creation_failed' => 'Error al crear la factura en Billingo.',
        'invoice_retrieval_failed' => 'Error al recuperar la factura en Billingo.',
        'customer_creation_failed' => 'Error al crear el cliente en Billingo.',
        'invoice_cancellation_failed' => 'Error al cancelar la factura en Billingo.',
        'invoice_cancellation_document_missing' => 'La factura ya está cancelada en Billingo, pero no se encontró su documento de cancelación - se requiere resolución manual.',
        'invoice_partial_credit_note_failed' => 'Error al crear la nota de crédito parcial en Billingo.',
        'invoice_pdf_failed' => 'Error al descargar el PDF de la factura en Billingo.',
        'invoice_public_url_failed' => 'Error al obtener el enlace público de la factura en Billingo.',
        'invoice_email_failed' => 'Error al enviar la factura por correo electrónico en Billingo.',
        'cancel_unsupported_provider' => 'El proveedor de facturación actual (:provider) no permite cancelar facturas.',
        'cancel_invalid_status' => 'Solo se puede cancelar una factura emitida (estado actual: :status).',
        'cancel_already_in_progress' => 'La cancelación de esta factura (#:id) ya está en curso en otro proceso.',
        'partial_credit_note_unsupported_provider' => 'El proveedor de facturación actual (:provider) no permite emitir una nota de crédito parcial.',
    ],

];
