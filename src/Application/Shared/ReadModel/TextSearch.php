<?php

declare(strict_types=1);

namespace App\Application\Shared\ReadModel;

use Normalizer;

/**
 * Recherche d'un texte, sans casse ni accents obligatoires, pour une liste filtrée en mémoire : la
 * même règle que la recherche en base (fonction DQL `SEARCHABLE`).
 */
final readonly class TextSearch
{
    /** « coeur » trouve « cœur », et l'inverse. */
    private const array LIGATURES = ['œ' => 'oe', 'æ' => 'ae'];

    private function __construct(
        private string $text,
    ) {
    }

    public static function fromRaw(?string $search): self
    {
        return new self(self::fold(trim($search ?? '')));
    }

    /**
     * Vrai si l'un de ces textes contient le texte cherché, ou s'il n'y a rien à chercher.
     */
    public function matches(?string ...$texts): bool
    {
        return array_any($texts, fn (?string $text): bool => str_contains(self::fold($text ?? ''), $this->text));
    }

    /**
     * La forme NFD sépare chaque lettre de ses accents, que l'expression retire.
     */
    private static function fold(string $text): string
    {
        $unaccented = (string) preg_replace('/[\x{0300}-\x{036f}]/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D));

        return strtr(mb_strtolower($unaccented), self::LIGATURES);
    }
}
