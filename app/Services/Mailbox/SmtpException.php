<?php

namespace App\Services\Mailbox;

use RuntimeException;
use Throwable;

/**
 * Échec d'envoi traduit en message lisible pour le club. Jamais le mot de passe ni la
 * réponse brute du serveur (qui peut reprendre l'identifiant ou les destinataires).
 */
final class SmtpException extends RuntimeException
{
    public const AUTHENTICATION = 'authentication';

    public const UNREACHABLE = 'unreachable';

    public const REJECTED = 'rejected';

    public function __construct(public readonly string $kind, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function authentication(?Throwable $previous = null): self
    {
        return new self(self::AUTHENTICATION, 'Envoi refusé : identifiant ou mot de passe de la boîte refusé par le serveur d\'envoi.', $previous);
    }

    public static function unreachable(?Throwable $previous = null): self
    {
        return new self(self::UNREACHABLE, 'Serveur d\'envoi de la boîte injoignable. Réessayez plus tard.', $previous);
    }

    public static function rejected(?Throwable $previous = null): self
    {
        return new self(self::REJECTED, 'Le serveur d\'envoi a refusé le message (destinataire, taille ou limite d\'envoi). Vérifiez et réessayez.', $previous);
    }
}
