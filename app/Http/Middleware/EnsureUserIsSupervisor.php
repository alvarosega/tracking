<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsSupervisor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->is_active) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Tu cuenta se encuentra inactiva o la sesión expiró.',
                ], 401);
            }

            if ($request->hasSession()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('login')->with('error', 'Tu cuenta se encuentra inactiva.');
        }

        if (!$user->canAccessWebPanel()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Acceso denegado. Se requieren permisos de supervisor o superadministrador.',
                ], 403);
            }

            abort(403, 'Acceso denegado. Se requieren permisos de supervisor o superadministrador.');
        }

        return $next($request);
    }
}
