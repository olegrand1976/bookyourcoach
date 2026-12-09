<?php

namespace App\Services\Mailbox;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * Confirmation forte de la connexion / déconnexion de la boîte commune, comme pour les
 * congés du club : mot de passe du compte, ou code courant de l'application 2FA (les
 * codes de récupération sont refusés, ils servent à retrouver l'accès).
 */
class MailboxActionConfirmation
{
    public const METHOD_PASSWORD = 'password';

    public const METHOD_TOTP = 'totp';

    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function isValid(User $user, string $method, #[SensitiveParameter] ?string $password, #[SensitiveParameter] ?string $code): bool
    {
        if ($method === self::METHOD_TOTP) {
            return $user->hasTwoFactorEnabled()
                && $this->twoFactor->verifyCode($user, (string) $code);
        }

        return $method === self::METHOD_PASSWORD
            && Hash::check((string) $password, (string) $user->password);
    }
}
