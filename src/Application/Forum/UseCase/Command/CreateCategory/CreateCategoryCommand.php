<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\CreateCategory;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class CreateCategoryCommand implements CommandInterface
{
    /**
     * @param string|null $parentId la racine qui l'accueille, `null` pour une racine
     * @param int|null    $position rang parmi ses sœurs, à partir de 1 ; `null` : la dernière place
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public ?string $parentId = null,
        public ?int $position = null,
    ) {
    }
}
