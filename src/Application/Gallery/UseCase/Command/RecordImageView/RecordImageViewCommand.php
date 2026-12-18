<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\RecordImageView;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class RecordImageViewCommand implements CommandInterface
{
    public function __construct(
        public string $imageId,
    ) {
    }
}
