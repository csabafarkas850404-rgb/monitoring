<?php

// Messages of the API's unified error format (App\Support\ApiErrorResponse) and
// of the app version check (App\Http\Middleware\EnforceMinimumAppVersion).

return [
    'unauthenticated' => 'You need to sign in.',
    'forbidden' => 'You do not have permission to perform this action.',
    'not_found' => 'The requested resource was not found.',
    'method_not_allowed' => 'This HTTP method is not allowed on this endpoint.',
    'validation_failed' => 'The submitted data is invalid.',
    'too_many_requests' => 'Too many requests. Please try again later.',
    'server_error' => 'An unexpected error occurred. Please try again later.',
    'bad_request' => 'Bad request.',
    'conflict' => 'The request conflicts with the current state of the resource.',
    'payload_too_large' => 'The request is too large.',
    'unsupported_media_type' => 'Unsupported content type.',
    'page_expired' => 'The request has expired. Please try again.',
    'service_unavailable' => 'The service is temporarily unavailable. Please try again later.',
    'app_check_failed' => 'Device verification failed. Update the app to the latest version and try again.',
    'request_failed' => 'The request could not be completed.',
    'app_update_required' => 'This version of the app is no longer supported. Please update to the latest version.',
];
