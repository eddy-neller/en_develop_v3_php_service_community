<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\UploadImage;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class UploadImageCommand implements CommandInterface
{
    public function __construct(
        public string $categoryId,
        public FileInterface $imageFile,
    ) {
    }
}
