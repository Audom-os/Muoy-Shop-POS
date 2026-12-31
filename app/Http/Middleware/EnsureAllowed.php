<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route middleware «allow:products» — any one of the listed User::PERMISSIONS is enough. */
class EnsureAllowed
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        abort_unless($request->user()?->allows(...$permissions), 403, 'គណនីនេះមិនមានសិទ្ធិប្រើមុខងារនេះទេ');

        return $next($request);
    }
}
