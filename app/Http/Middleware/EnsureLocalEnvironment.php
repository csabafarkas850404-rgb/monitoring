<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Csak APP_ENV=local alatt elérhető admin eszköz (a lokális reset, lásd
 * AdminLocalResetController) - minden más környezetben (dev, staging, production,
 * testing) 404. Az auth előtt fut (prioritási lista), lásd EnsureNotProduction.
 */
class EnsureLocalEnvironment
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local'), 404);

        return $next($request);
    }
}
