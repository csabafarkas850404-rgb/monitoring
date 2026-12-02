<?php

// Messages of the API's unified error format (App\Support\ApiErrorResponse) and
// of the app version check (App\Http\Middleware\EnforceMinimumAppVersion).

return [
    'unauthenticated' => 'Vous devez vous connecter.',
    'forbidden' => 'Vous n\'avez pas l\'autorisation d\'effectuer cette action.',
    'not_found' => 'La ressource demandée est introuvable.',
    'method_not_allowed' => 'Cette méthode HTTP n\'est pas autorisée sur ce point d\'accès.',
    'validation_failed' => 'Les données envoyées ne sont pas valides.',
    'too_many_requests' => 'Trop de requêtes. Veuillez réessayer plus tard.',
    'server_error' => 'Une erreur inattendue s\'est produite. Veuillez réessayer plus tard.',
    'bad_request' => 'Requête invalide.',
    'conflict' => 'La requête est en conflit avec l\'état actuel de la ressource.',
    'payload_too_large' => 'La requête est trop volumineuse.',
    'unsupported_media_type' => 'Type de contenu non pris en charge.',
    'page_expired' => 'La requête a expiré. Veuillez réessayer.',
    'service_unavailable' => 'Le service est temporairement indisponible. Veuillez réessayer plus tard.',
    'app_check_failed' => 'La vérification de l\'appareil a échoué. Mets l\'application à jour vers la dernière version et réessaie.',
    'request_failed' => 'La requête n\'a pas pu être traitée.',
    'app_update_required' => 'Cette version de l\'application n\'est plus prise en charge. Veuillez la mettre à jour vers la dernière version.',
];
