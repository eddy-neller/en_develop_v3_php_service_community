<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Jukebox;

use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongFile;
use App\Domain\Jukebox\ValueObject\SongId;
use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\Jukebox\ValueObject\SongTitle;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final readonly class SongMapper
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function toDomain(SongEntity $entity): Song
    {
        $ownerId = $entity->getOwnerId();

        return Song::reconstitute(
            id: SongId::fromString($entity->getId()->toString()),
            categoryId: CategoryId::fromString($entity->getCategory()->getId()->toString()),
            ownerId: $ownerId instanceof UuidInterface ? SongOwnerId::fromString($ownerId->toString()) : null,
            title: SongTitle::fromString($entity->getTitle()),
            file: SongFile::of($entity->getFileName(), $entity->getMsDuration(), $entity->getWeight()),
            listenCount: $entity->getListenCount(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, `createdAt` et nombre d'écoutes ne sont écrits qu'à la création : voir
     * `SongEntity`. La catégorie est posée par référence, sans lire sa ligne.
     */
    public function toDoctrine(Song $song, ?SongEntity $entity = null): SongEntity
    {
        if (!$entity instanceof SongEntity) {
            $entity = new SongEntity();
            $entity->setId(Uuid::fromString($song->getId()->toString()));
            $entity->setListenCount($song->getListenCount());
            $entity->setCreatedAt($song->getCreatedAt());
        }

        $categoryId = $song->getCategoryId()->toString();

        if ($entity->findCategoryId() !== $categoryId) {
            $entity->setCategory($this->em->getReference(CategoryEntity::class, Uuid::fromString($categoryId)));
        }

        $ownerId = $song->getOwnerId();
        $entity->setOwnerId($ownerId instanceof SongOwnerId ? Uuid::fromString($ownerId->toString()) : null);
        $entity->setTitle($song->getTitle()->toString());

        $file = $song->getFile();
        $entity->setFileName($file->getName());
        $entity->setMsDuration($file->getMsDuration());
        $entity->setWeight($file->getWeight());
        $entity->setUpdatedAt($song->getUpdatedAt());

        return $entity;
    }
}
