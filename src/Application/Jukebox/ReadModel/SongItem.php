<?php

declare(strict_types=1);

namespace App\Application\Jukebox\ReadModel;

use App\Domain\Jukebox\Model\Song;
use DateTimeImmutable;

/**
 * Le read model porte le **nom** du fichier dans le bucket, et la Presentation en construit l'URL
 * publique : une URL absolue dépend du déploiement, et mise en cache, elle survivrait à un
 * changement d'hôte public. Même raison pour l'auteur : il est là pour tous, la Presentation ne le
 * montre qu'à l'administrateur, et une même entrée de cache sert tout le monde.
 */
final readonly class SongItem
{
    public function __construct(
        public string $id,
        public string $categoryId,
        public ?string $ownerId,
        public string $title,
        public string $fileName,
        public int $msDuration,
        public int $weight,
        public int $listenCount,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromSong(Song $song): self
    {
        $file = $song->getFile();

        return new self(
            id: $song->getId()->toString(),
            categoryId: $song->getCategoryId()->toString(),
            ownerId: $song->getOwnerId()?->toString(),
            title: $song->getTitle()->toString(),
            fileName: $file->getName(),
            msDuration: $file->getMsDuration(),
            weight: $file->getWeight(),
            listenCount: $song->getListenCount(),
            createdAt: $song->getCreatedAt(),
            updatedAt: $song->getUpdatedAt(),
        );
    }
}
