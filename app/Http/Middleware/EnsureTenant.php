<?php

namespace App\Http\Middleware;

use App\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages of a community cannot be opened on the address of the system administrator panel. */
class EnsureTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app(Tenancy::class)->tenant) {
            return $request->path() === '/' && $request->isMethod('GET') ? redirect()->route('admin.login') : abort(404);
        }

        return $next($request);
    }
}
