<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiAuthException;
use App\Services\ApiConfirmationService;
use App\Services\IdentityConfirmationCodeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A kényes API-végpontok (fióktörlés, telefonszám a fiókban) friss
 * megerősítést kérnek ('api.confirmed') - a webes password.confirm
 * megfelelője. A megerősítést a POST /api/v1/auth/confirm adja (confirmation_token),
 * az app az X-Confirmation-Token fejlécben küldi. Hiányzó, lejárt vagy másik
 * userhez / bejelentkezéshez kötött tokennél 403 confirmation_required, a
 * válaszban a megerősítés módjával (confirmation_method: password | email_code).
 *
 * Csak a JwtAuthMiddleware és az 'api.gates' UTÁN használható: az utóbbi állítja
 * be a teljes usert (a JWT-claimekből épített részleges usernek nincs jelszava,
 * abból a megerősítés módja nem dönthető el).
 */
class RequireApiConfirmation
{
    public const string HEADER = 'X-Confirmation-Token';

    public function __construct(
        private readonly ApiConfirmationService $confirmations,
        private readonly IdentityConfirmationCodeService $confirmationCodes,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $claims = JwtAuthMiddleware::claims($request);

        if (! $this->confirmations->isValid($request->header(self::HEADER), $user->id, $claims->sessionId)) {
            throw ApiAuthException::confirmationRequired($this->confirmationCodes->isAvailableFor($user) ? 'email_code' : 'password');
        }

        return $next($request);
    }
}
