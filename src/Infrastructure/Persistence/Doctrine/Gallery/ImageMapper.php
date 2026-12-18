<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Gallery;

use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;

final readonly class ImageMapper
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function toDomain(ImageEntity $entity): Image
    {
        $ownerId = $entity->getOwnerId();

        return Image::reconstitute(
            id: ImageId::fromString($entity->getId()->toString()),
            categoryId: CategoryId::fromString($entity->getCategory()->getId()->toString()),
            ownerId: $ownerId instanceof \Ramsey\Uuid\UuidInterface ? ImageOwnerId::fromString($ownerId->toString()) : null,
            file: ImageFile::of($entity->getImageName(), $entity->getWidth(), $entity->getHeight(), $entity->getWeight()),
            viewCount: $entity->getViewCount(),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiant, `createdAt` et nombre de vues ne sont écrits qu'à la création : voir `ImageEntity`.
     * La catégorie est posée par référence, sans lire sa ligne.
     */
    public function toDoctrine(Image $image, ?ImageEntity $entity = null): ImageEntity
    {
        if (!$entity instanceof ImageEntity) {
            $entity = new ImageEntity();
            $entity->setId(Uuid::fromString($image->getId()->toString()));
            $entity->setViewCount($image->getViewCount());
            $entity->setCreatedAt($image->getCreatedAt());
        }

        $categoryId = $image->getCategoryId()->toString();

        if ($entity->findCategoryId() !== $categoryId) {
            $entity->setCategory($this->em->getReference(CategoryEntity::class, Uuid::fromString($categoryId)));
        }

        $ownerId = $image->getOwnerId();
        $entity->setOwnerId($ownerId instanceof ImageOwnerId ? Uuid::fromString($ownerId->toString()) : null);
        $file = $image->getFile();
        $entity->setImageName($file->getName());
        $entity->setWidth($file->getWidth());
        $entity->setHeight($file->getHeight());
        $entity->setWeight($file->getWeight());
        $entity->setUpdatedAt($image->getUpdatedAt());

        return $entity;
    }
}
