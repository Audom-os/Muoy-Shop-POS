<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The same answer for every visitor. For some minutes the CDN gives it again without waking the server; after that it still
 * answers at once with what it has, and fetches the new one meanwhile (resources/js/api.js then looks again).
 * Never on an address that answers with somebody's own data, and never together with «web»: an answer with cookies is not kept.
 */
class SharedAnswer
{
    public function handle(Request $request, Closure $next, int $seconds): Response
    {
        $response = $next($request);
        if ($request->isMethodCacheable() && $response->getStatusCode() === 200) {
            $response->headers->set('Cache-Control', "public, max-age=0, s-maxage={$seconds}, stale-while-revalidate=86400");
        }

        return $response;
    }
}
