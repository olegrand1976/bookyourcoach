<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceJsonResponse
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Ne pas forcer JSON pour les requêtes OPTIONS (preflight CORS)
        if ($request->isMethod('OPTIONS')) {
            return $next($request);
        }
        
        // Ne pas forcer JSON pour les webhooks Stripe (ils ont leur propre format)
        if ($request->is('api/stripe/webhook')) {
            return $next($request);
        }
        
        // Forcer le header Accept pour les requêtes API
        if ($request->is('api/*')) {
            $request->headers->set('Accept', 'application/json');
            // Ne pas forcer Content-Type sur les requêtes sans body, ni sur un envoi de
            // fichiers (multipart/form-data) : déclaré JSON, Laravel lirait le corps comme du
            // JSON et perdrait tous les champs du formulaire.
            if ($request->hasHeader('Content-Type')
                && ! str_starts_with(strtolower((string) $request->header('Content-Type')), 'multipart/form-data')) {
                $request->headers->set('Content-Type', 'application/json; charset=utf-8');
            }
        }
        
        $response = $next($request);
        
        // S'assurer que la réponse est en JSON UTF-8 pour les routes API (sauf OPTIONS, webhooks, fichiers binaires)
        if ($request->is('api/*') && !$request->isMethod('OPTIONS') && !$request->is('api/stripe/webhook')) {
            $current = $response->headers->get('Content-Type', '');
            // Ne pas écraser les réponses binaires (PDF, CSV, etc.)
            if (!$current || str_contains($current, 'application/json')) {
                $response->headers->set('Content-Type', 'application/json; charset=utf-8');
            }
        }
        
        return $response;
    }
}
