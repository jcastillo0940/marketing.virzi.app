<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTotpEnrollment
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ($user->allows('identity.manage') || $user->allows('campaign.send'))
            && ! $user->hasEnabledTwoFactorAuthentication()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Activa la autenticación de dos factores.'], 403)
                : redirect()->route('security.edit');
        }

        return $next($request);
    }
}
