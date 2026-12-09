<?php

namespace App\Http\Requests\ClubMailbox;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Déconnexion de la boîte commune : confirmation forte (mot de passe du compte ou
 * code 2FA). Le secret est vérifié par le contrôleur.
 */
class ConfirmMailboxActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirmation_method' => ['required', 'string', 'in:password,totp'],
            'password' => ['required_if:confirmation_method,password', 'nullable', 'string', 'max:255'],
            'code' => ['required_if:confirmation_method,totp', 'nullable', 'string', 'max:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmation_method.required' => 'Confirmez par votre mot de passe ou votre code 2FA.',
            'confirmation_method.in' => 'Méthode de confirmation inconnue.',
            'password.required_if' => 'Saisissez votre mot de passe.',
            'code.required_if' => 'Saisissez le code à 6 chiffres de votre application.',
        ];
    }
}
