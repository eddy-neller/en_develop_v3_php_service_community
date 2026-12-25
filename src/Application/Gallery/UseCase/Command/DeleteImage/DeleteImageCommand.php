<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\DeleteImage;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class DeleteImageCommand implements CommandInterface
{
    public function __construct(
        public string $imageId,
    ) {
    }
}
