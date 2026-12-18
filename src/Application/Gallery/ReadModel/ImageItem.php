<?php

declare(strict_types=1);

namespace App\Application\Gallery\ReadModel;

use App\Domain\Gallery\Model\Image;
use DateTimeImmutable;

/**
 * Le read model porte le **nom** du fichier dans le bucket, et la Presentation en construit l'URL
 * publique : une URL absolue dépend du déploiement, et mise en cache, elle survivrait à un
 * changement d'hôte public. Même raison pour l'auteur : il est là pour tous, la Presentation ne le
 * montre qu'à l'administrateur, et une même entrée de cache sert tout le monde.
 */
final readonly class ImageItem
{
    public function __construct(
        public string $id,
        public string $categoryId,
        public ?string $ownerId,
        public string $imageName,
        public int $width,
        public int $height,
        public int $weight,
        public int $viewCount,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromImage(Image $image): self
    {
        $file = $image->getFile();

        return new self(
            id: $image->getId()->toString(),
            categoryId: $image->getCategoryId()->toString(),
            ownerId: $image->getOwnerId()?->toString(),
            imageName: $file->getName(),
            width: $file->getWidth(),
            height: $file->getHeight(),
            weight: $file->getWeight(),
            viewCount: $image->getViewCount(),
            createdAt: $image->getCreatedAt(),
            updatedAt: $image->getUpdatedAt(),
        );
    }
}
