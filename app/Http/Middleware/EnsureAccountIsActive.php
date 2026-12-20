<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé perd l'accès tout de suite, y compris avec une session ou un
 * jeton obtenus avant sa désactivation (la connexion, elle, est déjà refusée).
 *
 * Placé juste après l'authentification (voir bootstrap/app.php).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_active === false) {
            $token = $user->currentAccessToken();
            if ($token && method_exists($token, 'delete')) {
                $token->delete();
            }

            if (Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }

            return response()->json([
                'success' => false,
                'message' => 'Ce compte est désactivé.',
            ], 401);
        }

        return $next($request);
    }
}
