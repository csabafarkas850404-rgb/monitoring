<?php

// Messages of the API's unified error format (App\Support\ApiErrorResponse) and
// of the app version check (App\Http\Middleware\EnforceMinimumAppVersion).

return [
    'unauthenticated' => 'Debes iniciar sesión.',
    'forbidden' => 'No tienes permiso para realizar esta acción.',
    'not_found' => 'No se encontró el recurso solicitado.',
    'method_not_allowed' => 'Este método HTTP no está permitido en este punto de acceso.',
    'validation_failed' => 'Los datos enviados no son válidos.',
    'too_many_requests' => 'Demasiadas solicitudes. Inténtalo de nuevo más tarde.',
    'server_error' => 'Se ha producido un error inesperado. Inténtalo de nuevo más tarde.',
    'bad_request' => 'Solicitud no válida.',
    'conflict' => 'La solicitud entra en conflicto con el estado actual del recurso.',
    'payload_too_large' => 'La solicitud es demasiado grande.',
    'unsupported_media_type' => 'Tipo de contenido no compatible.',
    'page_expired' => 'La solicitud ha caducado. Inténtalo de nuevo.',
    'service_unavailable' => 'El servicio no está disponible temporalmente. Inténtalo de nuevo más tarde.',
    'app_check_failed' => 'No se pudo verificar el dispositivo. Actualiza la aplicación a la última versión e inténtalo de nuevo.',
    'request_failed' => 'No se pudo completar la solicitud.',
    'app_update_required' => 'Esta versión de la aplicación ya no es compatible. Actualiza a la última versión.',
];
