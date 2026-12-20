<?php

namespace App\Services\Security;

use App\Mail\SecurityAlertMail;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Services\ClientIpResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Compte admin ou club connecté depuis une adresse IP ou un navigateur jamais vus
 * (connexions réussies des 180 derniers jours) : alerte au titulaire et au support.
 */
class NewAccessAlert
{
    public function __construct(private readonly ClientIpResolver $clientIp) {}

    public function verifier(Request $request, User $user, ?int $tentativeCourante = null): void
    {
        if (! in_array($user->role, (array) config('securite.roles_surveilles', [User::ROLE_ADMIN, User::ROLE_CLUB]), true)) {
            return;
        }
        $ip = $this->clientIp->resolve($request);
        $agent = mb_substr((string) $request->userAgent(), 0, 1000);

        try {
            $base = LoginAttempt::query()
                ->where('user_id', $user->id)
                ->where('successful', true)
                ->where('created_at', '>=', now()->subDays(180))
                ->when($tentativeCourante, fn ($q) => $q->where('id', '!=', $tentativeCourante));

            if (! (clone $base)->exists()) {
                return; // première connexion connue : rien à comparer
            }
            $ipConnue = $ip !== null && (clone $base)->where('ip_address', $ip)->exists();
            $agentConnu = $agent !== '' && (clone $base)->where('user_agent', $agent)->exists();
            if ($ipConnue && $agentConnu) {
                return;
            }
            $cle = 'alerte-acces:' . $user->id . ':' . sha1(($ip ?? '') . '|' . $agent);
            if (! Cache::add($cle, 1, 86400)) {
                return; // déjà signalé aujourd'hui
            }

            $mail = Mail::to($user->email);
            $support = (string) config('securite.alertes_email', '');
            if ($support !== '') {
                $mail->bcc($support);
            }
            $mail->send(new SecurityAlertMail(
                SecurityAlertMail::NOUVEL_ACCES,
                $user->first_name ?: ($user->name ?: ''),
                $ip,
                $agent,
            ));
        } catch (\Throwable $e) {
            Log::error('Alerte de nouvel accès non envoyée', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
