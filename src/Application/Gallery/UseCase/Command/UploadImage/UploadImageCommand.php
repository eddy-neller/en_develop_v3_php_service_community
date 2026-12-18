<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\UploadImage;

use App\Application\Shared\CQRS\Command\CommandInterface;
use App\Application\Shared\Port\FileInterface;

final readonly class UploadImageCommand implements CommandInterface
{
    /**
     * @param string|null $ownerId compte du modérateur qui dépose (le `sub` du JWT)
     */
    public function __construct(
        public ?string $ownerId,
        public string $categoryId,
        public FileInterface $imageFile,
    ) {
    }
}
