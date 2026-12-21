<?php

namespace App\Services\Security;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Verrouillage progressif PAR COMPTE, quelle que soit l'adresse IP de l'attaquant
 * (un robot qui change d'IP à chaque essai échappe aux limites par IP).
 *
 * N échecs dans la fenêtre → verrou de base, puis doublement à chaque nouveau verrou
 * dans les 24 h, plafonné. Le compteur vit dans le cache partagé (Redis en prod) : il
 * est le même pour toutes les instances Cloud Run. Il s'applique aussi aux adresses
 * inconnues, pour que la réponse ne révèle pas si un compte existe.
 *
 * « Mot de passe oublié » reste ouvert pendant le verrou et le lève une fois le mot
 * de passe réinitialisé : un tiers ne peut pas bloquer durablement un compte.
 */
class AccountLockout
{
    public function __construct(private readonly SecurityEventLogger $journal) {}

    private function cle(string $identifier): string
    {
        return substr(hash('sha256', strtolower(trim($identifier))), 0, 32);
    }

    /** Secondes restantes de verrou (0 = libre). */
    public function secondesRestantes(?string $identifier): int
    {
        if ($identifier === null || trim($identifier) === '') {
            return 0;
        }
        $jusqua = (int) Cache::get('verrou:jusqua:' . $this->cle($identifier), 0);

        return max(0, $jusqua - time());
    }

    public function estVerrouille(?string $identifier): bool
    {
        return $this->secondesRestantes($identifier) > 0;
    }

    /**
     * Coût comparable à une vraie vérification de mot de passe : un compte verrouillé
     * ne doit pas se reconnaître à une réponse plus rapide.
     */
    public function egaliserTemps(string $password): void
    {
        static $leurre = null;
        $leurre ??= Hash::make('leurre-' . bin2hex(random_bytes(8)));
        Hash::check($password, $leurre);
    }

    /** Compte un échec ; renvoie true si ce dernier pose un verrou. */
    public function enregistrerEchec(Request $request, ?string $identifier, ?User $user = null): bool
    {
        if ($identifier === null || trim($identifier) === '') {
            return false;
        }
        $cle = $this->cle($identifier);
        $seuil = max(1, (int) config('securite.verrou.seuil', 5));
        $fenetre = max(60, (int) config('securite.verrou.fenetre_minutes', 15) * 60);

        Cache::add('verrou:echecs:' . $cle, 0, $fenetre);
        $echecs = (int) Cache::increment('verrou:echecs:' . $cle);
        if ($echecs < $seuil) {
            return false;
        }

        Cache::add('verrou:niveau:' . $cle, 0, 86400);
        $niveau = max(1, (int) Cache::increment('verrou:niveau:' . $cle));
        $base = max(1, (int) config('securite.verrou.duree_minutes', 15)) * 60;
        $plafond = max($base, (int) config('securite.verrou.plafond_minutes', 1440) * 60);
        $duree = (int) min($plafond, $base * (2 ** min(10, $niveau - 1)));

        Cache::put('verrou:jusqua:' . $cle, time() + $duree, $duree);
        Cache::forget('verrou:echecs:' . $cle);

        $user ??= User::where('email', $identifier)->first();
        $this->journal->log($request, SecurityEventLogger::VERROUILLAGE, $identifier, $user?->role, [
            'duree_s' => $duree,
            'niveau' => $niveau,
            'compte_existe' => $user !== null,
        ]);

        if ($user !== null) {
            $this->alerter($request, $user, $duree);
        }

        return true;
    }

    public function effacerEchecs(?string $identifier): void
    {
        if ($identifier !== null && trim($identifier) !== '') {
            Cache::forget('verrou:echecs:' . $this->cle($identifier));
        }
    }

    /** Après réinitialisation du mot de passe : le titulaire a prouvé qu'il tient l'adresse. */
    public function lever(?string $identifier): void
    {
        if ($identifier === null || trim($identifier) === '') {
            return;
        }
        $cle = $this->cle($identifier);
        Cache::forget('verrou:echecs:' . $cle);
        Cache::forget('verrou:jusqua:' . $cle);
        Cache::forget('verrou:niveau:' . $cle);
    }

    private function alerter(Request $request, User $user, int $duree): void
    {
        try {
            $mail = Mail::to($user->email);
            $support = (string) config('securite.alertes_email', '');
            if ($support !== '') {
                $mail->bcc($support);
            }
            $mail->send(new SecurityAlertMail(
                SecurityAlertMail::VERROUILLAGE,
                $user->first_name ?: ($user->name ?: ''),
                app(\App\Services\ClientIpResolver::class)->resolve($request),
                (string) $request->userAgent(),
                (int) ceil($duree / 60),
            ));
        } catch (\Throwable $e) {
            Log::error('Alerte de verrouillage non envoyée', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
