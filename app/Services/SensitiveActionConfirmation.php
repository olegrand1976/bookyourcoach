<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Confirmation forte d'une action sensible : mot de passe du compte, ou code courant de
 * l'application 2FA (même règle que la confirmation des congés club). Les codes de
 * récupération sont refusés : ils servent à retrouver l'accès, pas à valider une action.
 */
class SensitiveActionConfirmation
{
    public const METHOD_PASSWORD = 'password';

    public const METHOD_TOTP = 'totp';

    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function isValid(User $user, string $method, ?string $password, ?string $code): bool
    {
        if ($method === self::METHOD_TOTP) {
            return $user->hasTwoFactorEnabled()
                && $this->twoFactor->verifyCode($user, (string) $code);
        }

        if ($method === self::METHOD_PASSWORD) {
            return Hash::check((string) $password, (string) $user->password);
        }

        return false;
    }
}
