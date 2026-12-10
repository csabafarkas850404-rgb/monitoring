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

    'customer_type_label' => 'Tipo de cliente',
    'customer_type_individual' => 'Particular',
    'customer_type_company' => 'Empresa',
    'name_label_individual' => 'Nombre',
    'name_label_company' => 'Razón social',
    'tax_number_label' => 'Número fiscal / de IVA',
    'tax_number_help_hu' => 'Número fiscal húngaro, p. ej. 12345678-1-42 (obligatorio para empresas; consta en la factura).',
    'tax_number_help_eu' => 'Número de IVA intracomunitario con prefijo de país, p. ej. DE123456789. Se verifica en directo con VIES; si es válido, la factura se emite sin IVA con inversión del sujeto pasivo.',
    'tax_number_help_us' => 'EIN estadounidense, p. ej. 12-3456789 (opcional).',
    'tax_number_help_au' => 'ABN australiano, 11 dígitos (opcional).',
    'tax_number_help_other' => 'Identificador fiscal (opcional, consta en la factura).',
    'tax_number' => [
        'required_hu' => 'El número fiscal es obligatorio para las empresas húngaras.',
        'invalid_hu' => 'Número fiscal húngaro no válido (formato 12345678-1-42; también se comprueba el dígito de control).',
        'invalid_eu' => 'Número de IVA no válido: indícalo con el prefijo de país, p. ej. DE123456789.',
        'invalid_us' => 'EIN no válido, el formato es 12-3456789.',
        'invalid_au' => 'ABN no válido (11 dígitos, la suma de control no coincide).',
        'vies_invalid' => 'VIES indica que este número de IVA no es válido.',
        'reverse_charge_notice' => 'Tu número de IVA ha sido confirmado (VIES): tus facturas se emiten sin IVA con inversión del sujeto pasivo.',
        'vies_unavailable_notice' => 'VIES no pudo confirmar tu número de IVA ahora, así que las facturas se emiten con IVA. Guarda tus datos de nuevo más tarde y lo volveremos a comprobar.',
        'verified_hint' => 'Confirmado por VIES: inversión del sujeto pasivo.',
    ],

    'vat_revoked' => [
        'subject' => 'Tu número de IVA ya no es válido',
        'intro' => 'Según la comprobación de VIES, el número de IVA :number ya no es válido.',
        'consequence' => 'Por ello ya no se aplica la inversión del sujeto pasivo: tus próximas facturas incluirán IVA. Si tu número es válido o tienes uno nuevo, introdúcelo en tus datos de facturación y lo confirmaremos de nuevo.',
        'action' => 'Datos de facturación',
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
