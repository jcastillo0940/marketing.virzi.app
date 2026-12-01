<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $state = $user instanceof User ? ($user->is_active ? 'active' : 'inactive') : 'guest';

        $verificationRoute = $request->routeIs('verification.notice', 'verification.verify', 'verification.send');
        $passwordRoute = $request->routeIs('password.request', 'password.email', 'password.reset', 'password.update');

        if ($user instanceof User && ! $user->is_active && ! $verificationRoute) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if (! $passwordRoute) {
                return redirect()->route('login');
            }
        }

        return $next($request);
    }
}
