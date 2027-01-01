<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks an action on the public sandbox, where visitors share the demo account. It runs before the
 * validation, which can already look up a host given by the visitor.
 */
class DenyInSandbox
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if((bool) config('yaffa.sandbox_mode'), Response::HTTP_FORBIDDEN, __('This action is not allowed in sandbox mode.'));

        return $next($request);
    }
}
