<?php

namespace App\Services\Mailbox;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Assainit le HTML d'un e-mail reçu (symfony/html-sanitizer, liste blanche W3C).
 *
 * Retirés : scripts, gestionnaires on*, formulaires, cadres, objets, <style>, liens
 * javascript:/data:, images intégrées cid:. Conservés : mise en forme, styles en
 * ligne, liens http(s)/mailto/tel, images https/data. Les images distantes restent
 * dans le HTML mais l'écran les bloque (règle de sécurité du cadre isolé) tant que
 * l'utilisateur ne demande pas « Afficher les images ».
 */
class MailHtmlSanitizer
{
    private ?HtmlSanitizer $sanitizer = null;

    public function __construct(private readonly int $maxInputLength = 1_000_000) {}

    public function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $clean = trim($this->sanitizer()->sanitize($html));

        return $clean === '' ? null : $clean;
    }

    /** Le HTML assaini contient-il des images distantes (pixels de suivi possibles) ? */
    public static function hasRemoteImages(?string $html): bool
    {
        return $html !== null && preg_match('/<img\b[^>]*\bsrc\s*=\s*["\']?\s*https?:/i', $html) === 1;
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowAttribute('style', '*')
            ->allowAttribute('align', '*')
            ->allowAttribute('bgcolor', '*')
            ->allowAttribute('color', ['font'])
            ->allowAttribute('width', '*')
            ->allowAttribute('height', '*')
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeLinks(false)
            ->allowRelativeMedias(false)
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank')
            ->dropElement('style')
            ->dropElement('title')
            ->withMaxInputLength($this->maxInputLength);

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}
