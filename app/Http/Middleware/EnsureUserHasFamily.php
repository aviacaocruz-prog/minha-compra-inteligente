<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasFamily
{
    public function handle(Request $request, Closure $next): Response
    {
        $family = $request->user()?->activeFamily();

        if (! $family) {
            return redirect()->route('familia.criar');
        }

        View::share('familia', $family);

        return $next($request);
    }
}
