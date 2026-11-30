<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->status === 'inativo') {
            $user->currentAccessToken()?->delete();
            abort(403, 'Usuário inativo.');
        }

        if (! $user?->canAuthenticate()) {
            $user?->currentAccessToken()?->delete();

            throw new AuthenticationException;
        }

        return $next($request);
    }
}
