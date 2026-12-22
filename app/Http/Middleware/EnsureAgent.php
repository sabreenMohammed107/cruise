<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The agent portal (/agent, routes/web.php): signed-in website users with the role "agent" only. Customers get a 403;
 * guests are sent to the sign-in page first by auth:web, which runs before this.
 */
class EnsureAgent
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user('web')?->isAgent(), 403);

        return $next($request);
    }
}
