<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApiUpdateLocaleRequest;
use App\Models\User;
use Illuminate\Http\Response;

/**
 * A user mentett nyelve a mobil API-n (PUT /api/v1/account/locale) - a webes
 * SwitchLanguageController megfelelője: a nyelvválasztó sütije helyett az app
 * küldi a választott nyelvet. A mentett nyelv (users.locale) adja az e-mailek és
 * a push-értesítések nyelvét; a kérések nyelvét (Accept-Language) ez nem érinti.
 */
class LocaleController extends Controller
{
    public function update(ApiUpdateLocaleRequest $request): Response
    {
        // A JWT-claimekből épített részleges userre nem mentünk: friss modell
        // (az update() lefuttatja a User::booted() cache-törléseit).
        $user = User::query()->findOrFail($request->user()->id);
        $locale = $request->validated('locale');

        if ($user->locale !== $locale) {
            $user->update(['locale' => $locale]);
        }

        return response()->noContent();
    }
}
