<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppConfigResource;

/**
 * GET /api/v1/app/config - a mobilapp indulási konfigurációja (publikus,
 * hitelesítés nélkül): minimum/legújabb verzió és tárhely-URL platformonként,
 * az engedélyezett belépési módok, a támogatott nyelvek és a jogi/support
 * oldalak webes URL-je. Lásd App\Http\Resources\AppConfigResource.
 */
class AppConfigController extends Controller
{
    public function __invoke(): AppConfigResource
    {
        return new AppConfigResource(null);
    }
}
