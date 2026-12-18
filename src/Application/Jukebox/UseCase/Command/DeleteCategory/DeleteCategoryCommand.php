<?php

declare(strict_types=1);

namespace App\Application\Jukebox\UseCase\Command\DeleteCategory;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteCategoryCommand implements CommandInterface
{
    public function __construct(
        public string $categoryId,
    ) {
    }
}
