<?php

return [

    'title' => 'Perfil',
    'page_description' => 'Tus datos básicos (nombre, tipo de cuenta, empresa, uso previsto, zona horaria) y tu foto de perfil.',
    'nav_label' => 'Mi perfil',

    'avatar_title' => 'Foto de perfil',
    'avatar_dropzone_hint' => 'Arrastre una imagen aquí, o haga clic para buscarla',
    'avatar_zoom_label' => 'Ampliación',
    'avatar_save_button' => 'Guardar',
    'avatar_cancel_button' => 'Cancelar',
    'avatar_upload_error' => 'No se pudo subir la imagen. Inténtelo de nuevo.',
    'avatar_throttled' => 'Demasiados intentos. Inténtalo de nuevo en :time.',
    'avatar_saved' => 'Guardado',
    'avatar_remove_button' => 'Eliminar foto de perfil',
    'avatar_remove_confirm' => '¿Seguro que quieres eliminar tu foto de perfil? En su lugar se mostrará la inicial de tu nombre.',
    'avatar_removed' => 'Se ha eliminado tu foto de perfil.',

    'name_label' => 'Nombre',
    'account_type_label' => 'Tipo de cuenta',
    'account_type_individual' => 'Particular',
    'account_type_company' => 'Empresa',
    'company_name_label' => 'Nombre de la empresa',
    'website_label' => 'Sitio web',
    'website_company_label' => 'Sitio web de la empresa',
    'website_hint' => 'Dirección completa, p. ej. https://ejemplo.es',
    'company_size_label' => 'Tamaño de la empresa',
    'job_title_label' => 'Cargo',
    'use_case_label' => 'Uso previsto',
    'timezone_label' => 'Zona horaria',
    'timezone_hint' => 'Las horas (caídas, notificaciones, comprobaciones) se muestran en esta zona horaria. Por defecto está preseleccionada la del sistema (:default). Los límites de mes del informe mensual siguen la zona horaria del sistema.',
    'not_specified' => '– Sin especificar –',

    'company_size' => [
        '1' => 'Solo yo',
        '2_10' => '2–10 personas',
        '11_50' => '11–50 personas',
        '51_200' => '51–200 personas',
        '201_plus' => 'Más de 200 personas',
    ],

    'use_case' => [
        'own_websites' => 'Mis propios sitios web',
        'client_websites' => 'Sitios web de clientes',
        'saas_product' => 'Producto SaaS',
        'ecommerce' => 'Tienda online',
        'other' => 'Otro',
    ],

    'save_button' => 'Guardar',
    'profile_updated' => 'Su perfil se ha actualizado.',
    'monthly_report_label' => 'Recibir el informe mensual por correo',
    'monthly_report_hint' => 'El resumen del informe mensual de los planes de agencia (Premium, Platinum), el día 1 de cada mes. Si lo desactivas, el informe sigue disponible en el sitio.',
];
