<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Az api/* kérések egységes hibaformátuma: {"message": lokalizált szöveg,
 * "error": snake_case kód}, validációnál ezen felül "errors" (error:
 * validation_failed). A bootstrap/app.php exception-renderelője hívja; a
 * webes kérések válasza nem változik.
 *
 * Csak a RENDERELÉST érinti: a hibák jelentése (report(), így az
 * error-reporter rögzítése is) a renderelő előtt, változatlanul megtörténik.
 * A 401-es hibákat a JwtAuthMiddleware maga adja (token_missing stb.), a
 * 403-as kapukat az EnsureApiAccessGates (account_suspended stb.), a 426-ot az
 * EnforceMinimumAppVersion - ezek HttpResponseException-ként érkezve
 * érintetlenül maradnak.
 *
 * Az 500-as válasz SOHA nem tartalmaz részletet (kivételszöveg, nyom) - még
 * APP_DEBUG mellett sem.
 */
final class ApiErrorResponse
{
    /**
     * HTTP státusz => gépi hibakód. Itt nem szereplő 4xx: request_failed,
     * 5xx: server_error.
     *
     * @var array<int, string>
     */
    private const array CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        413 => 'payload_too_large',
        415 => 'unsupported_media_type',
        419 => 'page_expired',
        429 => 'too_many_requests',
        503 => 'service_unavailable',
    ];

    /**
     * Ezeknél a kódoknál a kivétel saját (a fejlesztő által megadott,
     * lokalizált) üzenete megmarad - pl. abort(403, __('...')). A többinél a
     * keretrendszer angol alapüzenete jönne (pl. "Too Many Attempts."), ezért
     * ott mindig a saját fordításunk.
     *
     * @var list<string>
     */
    private const array CUSTOM_MESSAGE_CODES = ['bad_request', 'forbidden', 'conflict', 'request_failed'];

    public static function isApiRequest(Request $request): bool
    {
        return $request->is('api/*');
    }

    /**
     * Null, ha a kivételt nem nekünk kell renderelni (nem api/* kérés, vagy
     * egy kész választ hordozó HttpResponseException).
     */
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::isApiRequest($request) || $e instanceof HttpResponseException) {
            return null;
        }

        // A middleware-lánc előtt keletkezett hibáknál (404, 405) a csoport
        // nyelv-middleware-e még nem futott.
        app(ApiLocale::class)->apply($request);

        if ($e instanceof ValidationException) {
            return self::json('validation_failed', Response::HTTP_UNPROCESSABLE_ENTITY, ['errors' => $e->errors()]);
        }

        if ($e instanceof AuthenticationException) {
            return self::json('unauthenticated', Response::HTTP_UNAUTHORIZED);
        }

        if ($e instanceof HttpExceptionInterface) {
            return self::fromHttpException($e);
        }

        return self::json('server_error', Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    private static function fromHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $headers = $e->getHeaders();

        $code = self::CODES[$status] ?? ($status >= 500 ? 'server_error' : ($status === 422 ? 'validation_failed' : 'request_failed'));

        if ($status === Response::HTTP_TOO_MANY_REQUESTS && ! isset($headers['Retry-After'])) {
            $headers['Retry-After'] = 60;
        }

        $message = trim($e->getMessage());

        // A policy-elutasítás (AuthorizationException) alapüzenete angol keretrendszer-szöveg.
        $isStockAuthorizationMessage = $e instanceof AccessDeniedHttpException && $e->getPrevious() instanceof AuthorizationException;
        $useCustomMessage = $message !== '' && in_array($code, self::CUSTOM_MESSAGE_CODES, true) && ! $isStockAuthorizationMessage;

        return self::json($code, $status, [], $headers, $useCustomMessage ? $message : null);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, mixed>  $headers
     */
    private static function json(string $code, int $status, array $extra = [], array $headers = [], ?string $message = null): JsonResponse
    {
        return response()->json([
            'message' => $message ?? __('api-errors.'.$code),
            'error' => $code,
            ...$extra,
        ], $status, $headers);
    }
}
