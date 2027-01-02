<?php

namespace App\Http\Middleware;

use App\Support\Push;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Whoever changes something in the shop's own area makes the other open apps look again, so that they need not ask all the time. */
class TellOthers
{
    public function __construct(private Push $push) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->isSuccessful()) {
            $this->push->news();
        }

        return $response;
    }
}
