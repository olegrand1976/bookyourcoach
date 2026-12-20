<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réponses d'erreur de l'API : jamais de détail technique côté client hors mode debug.
 *
 * Beaucoup de contrôleurs renvoient encore le message de l'exception (« error »,
 * « trace », message concaténé) : requêtes SQL, chemins, noms de tables. Plutôt que
 * de compter sur chaque bloc catch, on remplace ici le corps des réponses 500 par un
 * message générique et on retire les clés de débogage de toute réponse d'erreur.
 * Le détail reste dans les journaux.
 */
class HideServerErrorDetails
{
    public const GENERIC_MESSAGE = 'Une erreur interne est survenue. Réessayez plus tard ou contactez le support.';

    /** Clés de débogage retirées de toute réponse d'erreur (4xx et 5xx). */
    private const DEBUG_KEYS = ['trace', 'exception', 'file', 'line', 'debug', 'sql'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('app.debug') || ! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
            return $response;
        }

        $data = $response->getData(true);
        if (! is_array($data)) {
            return $response;
        }

        // 500 : erreur imprévue, le message est presque toujours celui de l'exception.
        // 502/503 portent des messages choisis (service tiers indisponible) : simple nettoyage.
        if ($response->getStatusCode() === 500) {
            $response->setData([
                'success' => false,
                'message' => self::GENERIC_MESSAGE,
            ]);

            return $response;
        }

        $cleaned = array_diff_key($data, array_flip(self::DEBUG_KEYS));
        if (isset($cleaned['error']) && is_string($cleaned['error']) && $this->looksTechnical($cleaned['error'])) {
            unset($cleaned['error']);
        }
        if (isset($cleaned['message']) && is_string($cleaned['message']) && $this->looksTechnical($cleaned['message'])) {
            $cleaned['message'] = 'La demande n\'a pas pu être traitée.';
        }
        if ($cleaned !== $data) {
            $response->setData($cleaned);
        }

        return $response;
    }

    /** Message d'exception de base de données ou de PHP, pas un message pour l'utilisateur. */
    private function looksTechnical(string $message): bool
    {
        return (bool) preg_match('/SQLSTATE|Integrity constraint|Duplicate entry|Undefined (array key|variable|index|property)|Call to (a member|undefined)|\.php\b|Stack trace|vendor\//i', $message);
    }
}
