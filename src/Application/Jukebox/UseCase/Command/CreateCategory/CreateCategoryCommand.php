<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\CreateCategory;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class CreateCategoryCommand implements CommandInterface
{
    /**
     * @param string|null $parentId `null` : une catégorie racine
     */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $parentId = null,
    ) {
    }
}
