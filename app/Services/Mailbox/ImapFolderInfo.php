<?php

namespace App\Services\Mailbox;

/**
 * Dossier de la boîte, tel que LIST le décrit : chemin IMAP brut (UTF-7 modifié, à
 * renvoyer tel quel au serveur), nom lisible, attributs (\Sent, \Trash, \Noselect…).
 */
final class ImapFolderInfo
{
    /**
     * @param  list<string>  $flags
     */
    public function __construct(
        public readonly string $path,
        public readonly string $name,
        public readonly array $flags = [],
    ) {}

    public function hasFlag(string $flag): bool
    {
        foreach ($this->flags as $candidate) {
            if (strcasecmp($candidate, $flag) === 0) {
                return true;
            }
        }

        return false;
    }

    public function selectable(): bool
    {
        return ! $this->hasFlag('\\Noselect') && ! $this->hasFlag('\\NonExistent');
    }
}
