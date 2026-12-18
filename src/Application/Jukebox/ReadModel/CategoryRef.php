<?php

declare(strict_types=1);

namespace App\Application\Jukebox\ReadModel;

/**
 * Une catégorie citée par une autre (parent, ancêtre, enfant) : de quoi afficher un lien, rien de plus.
 */
final readonly class CategoryRef
{
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
    ) {
    }
}
