<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\ApiConfirmationService;
use App\Services\JwtService;
use Illuminate\Support\Str;

/**
 * Access token és confirmation_token kiadása közvetlenül a szolgáltatásokból
 * (a tesztelt végpont előfeltételéhez; maguk a végpontokat a
 * ConfirmationControllerTest fedi le).
 */
trait IssuesApiTokens
{
    /**
     * @return array{token: string, sid: string}
     */
    protected function accessTokenFor(User $user, ?string $sessionId = null): array
    {
        $sessionId ??= (string) Str::uuid();

        return ['token' => app(JwtService::class)->generate($user, $sessionId)->token, 'sid' => $sessionId];
    }

    /**
     * Az Authorization és az X-Confirmation-Token fejléc egy "friss megerősítésű"
     * bejelentkezéshez.
     *
     * @return array{Authorization: string, X-Confirmation-Token: string}
     */
    protected function confirmedHeadersFor(User $user): array
    {
        ['token' => $accessToken, 'sid' => $sessionId] = $this->accessTokenFor($user);

        return [
            'Authorization' => 'Bearer '.$accessToken,
            'X-Confirmation-Token' => app(ApiConfirmationService::class)->issue($user, $sessionId)['token'],
        ];
    }
}
