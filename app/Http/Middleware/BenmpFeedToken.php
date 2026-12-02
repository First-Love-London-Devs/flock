<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the BENMP feed for Poimen with its own long random token, sent as
 * "Authorization: Bearer <token>". No token configured (or a short one)
 * means the feed does not exist: 404, so nobody can probe for it. A wrong
 * or missing token is a 401. When BENMP_FEED_TENANT is set, any other
 * tenant answers 404 even with the right token.
 */
class BenmpFeedToken
{
    /** Anything shorter is not a real secret; treat the feed as off. */
    public const MIN_LENGTH = 40;

    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.benmp_feed.token');
        abort_if(strlen($expected) < self::MIN_LENGTH, 404);

        $tenant = config('services.benmp_feed.tenant');
        abort_if(filled($tenant) && (string) tenant()?->getTenantKey() !== (string) $tenant, 404);

        $given = (string) $request->bearerToken();
        abort_unless($given !== '' && hash_equals($expected, $given), 401);

        return $next($request);
    }
}
