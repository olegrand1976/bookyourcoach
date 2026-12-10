<?php

namespace App\Services\Mailbox;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Assainit le texte saisi dans l'éditeur (message envoyé, signature du club) : mise en
 * forme minimale seulement (paragraphes, gras, italique, souligné, listes, liens http(s)
 * et mailto, citation). Ni style, ni image, ni script, ni formulaire.
 */
class OutgoingMailSanitizer
{
    private const ELEMENTS = ['p', 'br', 'div', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote'];

    private ?HtmlSanitizer $sanitizer = null;

    public function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return trim($this->sanitizer()->sanitize($html));
    }

    /** Texte brut équivalent (partie text/plain du message). */
    public static function toText(string $html): string
    {
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $html) ?? $html;
        $text = preg_replace('/<\s*li[^>]*>/i', "\n- ", $text) ?? $text;
        $text = preg_replace('/<\s*\/(p|div|blockquote|ul|ol)\s*>/i', "\n\n", $text) ?? $text;
        $text = preg_replace('/<a\b[^>]*href\s*=\s*"([^"]+)"[^>]*>(.*?)<\/a>/is', '$2 <$1>', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer !== null) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            ->allowElement('a', ['href'])
            ->withMaxInputLength(500_000);
        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}
