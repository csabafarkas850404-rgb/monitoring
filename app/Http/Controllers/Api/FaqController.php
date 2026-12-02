<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FaqCategoryResource;
use App\Services\FaqContentService;
use Illuminate\Http\JsonResponse;

/**
 * A GYIK a mobil API-n (a webes FaqController megfelelője, közös
 * App\Services\FaqContentService mögött). Nyilvános, bejelentkezés nélkül is
 * elérhető (a belépési problémákhoz is kell); a nyelvet az Accept-Language
 * adja. Nincs lapozás: a teljes tartalom kicsi és cache-elt.
 */
class FaqController extends Controller
{
    public function index(FaqContentService $faqContentService): JsonResponse
    {
        // A tartalom a kérés nyelvétől függ, nyilvános, rövid ideig cache-elhető.
        return FaqCategoryResource::collection($faqContentService->getLocalized())
            ->response()
            ->header('Cache-Control', 'public, max-age=300')
            ->header('Vary', 'Accept-Language');
    }
}
