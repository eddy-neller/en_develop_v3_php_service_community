<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

/**
 * Ce que les sujets d'une catégorie y ont écrit, sans ceux de ses sous-catégories.
 */
final readonly class CategoryActivity
{
    /**
     * @param int<0, max> $postCount messages de ses propres sujets (stocké)
     */
    public function __construct(
        public int $postCount,
        public ?LastPost $lastPost,
    ) {
    }
}
