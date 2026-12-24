<?php

declare(strict_types=1);

namespace App\Application\Shared\ReadModel;

/**
 * Recherche d'un texte dans un intitulé, sans casse, pour une liste filtrée en mémoire. Les accents
 * peuvent s'omettre : « noel » trouve « Noël » par son slug, qui n'en a plus.
 */
final readonly class TitleSearch
{
    private function __construct(
        private string $text,
        private string $slugPart,
    ) {
    }

    public static function fromRaw(?string $search): self
    {
        $text = mb_strtolower(trim($search ?? ''));

        // Un autre caractère n'existe pas dans un slug : le retirer trouverait des intitulés sans rapport.
        $slugPart = 1 === preg_match('/^[a-z0-9 -]+$/', $text) ? trim((string) preg_replace('/[ -]+/', '-', $text), '-') : '';

        return new self($text, $slugPart);
    }

    public function matches(string $title, string $slug): bool
    {
        return '' === $this->text
            || str_contains(mb_strtolower($title), $this->text)
            || ('' !== $this->slugPart && str_contains($slug, $this->slugPart));
    }
}
