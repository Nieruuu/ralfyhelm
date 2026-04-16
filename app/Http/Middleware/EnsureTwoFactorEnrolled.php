<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorEnrolled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        if ($request->routeIs('two-factor.required', 'logout', 'password.confirm')
            || $request->is('livewire/*')
            || $request->is('two-factor-challenge*')) {
            return $next($request);
        }

        if (is_null($user->two_factor_confirmed_at)) {
            return redirect()->route('two-factor.required');
        }

        return $next($request);
    }
}
