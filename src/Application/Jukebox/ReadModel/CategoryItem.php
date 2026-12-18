<?php

declare(strict_types=1);

namespace App\Application\Jukebox\ReadModel;

use DateTimeImmutable;

/**
 * Une catégorie placée dans l'arbre. Tout ce qui dépend de sa position (`level`, `ancestors`,
 * `children`, `totalSongCount`) est calculé à la lecture, sur l'arbre chargé en une requête : rien
 * de tout cela n'est stocké, donc rien ne peut dériver quand une branche se déplace.
 */
final readonly class CategoryItem
{
    /**
     * @param int<0, max>       $level          0 pour une catégorie racine
     * @param int<0, max>       $songCount      morceaux rangés directement dans la catégorie (stocké)
     * @param int<0, max>       $totalSongCount morceaux de toute la branche, la catégorie comprise (calculé)
     * @param list<CategoryRef> $ancestors      de la racine au parent : le fil d'Ariane
     * @param list<CategoryRef> $children       sous-catégories directes, par intitulé
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public ?string $description,
        public ?string $parentId,
        public int $level,
        public int $songCount,
        public int $totalSongCount,
        public array $ancestors,
        public array $children,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }
}
