<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\UploadImage;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\Port\GalleryImageValidatorInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use Exception;
use LogicException;

/**
 * Dépôt d'une image, fichier et catégorie ensemble : l'ancienne API créait d'abord une image sans
 * fichier, puis l'envoyait par une seconde route ; une image sans fichier n'a pas de sens ici.
 *
 * Le dépôt dans le bucket se fait **hors** transaction : c'est un appel réseau, borné à 30 s, qu'on
 * ne tient pas sous verrou. Il précède le commit, si bien qu'un échec de la transaction laisse un
 * objet que rien ne référence : il est retiré aussitôt. Le compteur de la catégorie, lui, suit
 * l'image dans la transaction (`ImageRepositoryInterface::add()`).
 */
final readonly class UploadImageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
        private CategoryRepositoryInterface $categories,
        private GalleryImageValidatorInterface $imageValidator,
        private GalleryImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(UploadImageCommand $command): ImageItem
    {
        // La route est réservée aux modérateurs : un token sans `sub` est une erreur de configuration.
        $ownerId = ImageOwnerId::fromString($command->ownerId ?? throw new LogicException('An image needs an owner.'));
        $categoryId = CategoryId::fromString($command->categoryId);
        $dimensions = $this->imageValidator->validate($command->imageFile);
        $weight = $command->imageFile->getSize();
        $imageName = $this->imageStorage->store($command->imageFile);

        try {
            $image = $this->transactional->transactional(function () use ($ownerId, $categoryId, $dimensions, $weight, $imageName): Image {
                if (!$this->categories->findById($categoryId) instanceof Category) {
                    throw new CategoryNotFoundException('The category does not exist.');
                }

                $image = Image::upload(
                    id: $this->images->nextIdentity(),
                    categoryId: $categoryId,
                    ownerId: $ownerId,
                    file: ImageFile::of($imageName, $dimensions['width'], $dimensions['height'], $weight),
                    now: $this->clock->now(),
                );

                $this->images->add($image);
                $this->eventBus->publishAll($image->releaseEvents());

                return $image;
            });
        } catch (Exception $exception) {
            $this->imageStorage->remove($imageName);

            throw $exception;
        }

        return ImageItem::fromImage($image);
    }
}
