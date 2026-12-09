<?php

namespace App\Services\Mailbox;

use RuntimeException;
use Throwable;

/**
 * Échec IMAP traduit en message lisible pour le club. Le message ne contient jamais
 * le mot de passe ni le texte brut du serveur (qui peut reprendre l'identifiant).
 */
final class ImapException extends RuntimeException
{
    public const AUTHENTICATION = 'authentication';

    public const UNREACHABLE = 'unreachable';

    public const PROTOCOL = 'protocol';

    public const UNSUPPORTED = 'unsupported';

    public function __construct(public readonly string $kind, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function authentication(?Throwable $previous = null): self
    {
        return new self(self::AUTHENTICATION, 'Identifiant ou mot de passe refusé par le serveur de la boîte.', $previous);
    }

    public static function unreachable(?Throwable $previous = null): self
    {
        return new self(self::UNREACHABLE, 'Serveur de la boîte injoignable : vérifiez l\'adresse du serveur et le port, ou réessayez plus tard.', $previous);
    }

    public static function unsupported(?Throwable $previous = null): self
    {
        return new self(self::UNSUPPORTED, 'Le serveur de la boîte ne permet pas de déplacer un e-mail sans risque (extension MOVE absente) : faites-le dans la boîte.', $previous);
    }

    public static function protocol(?Throwable $previous = null): self
    {
        return new self(self::PROTOCOL, 'Le serveur de la boîte a répondu de façon inattendue. Réessayez plus tard.', $previous);
    }
}
