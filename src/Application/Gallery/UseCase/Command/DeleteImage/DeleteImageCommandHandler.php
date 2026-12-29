<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\DeleteImage;

use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\ImageId;

final readonly class DeleteImageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
        private GalleryImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteImageCommand $command): void
    {
        $imageId = ImageId::fromString($command->imageId);

        $imageName = $this->transactional->transactional(function () use ($imageId): string {
            $image = $this->images->findByIdForUpdate($imageId);

            if (!$image instanceof Image) {
                throw new ImageNotFoundException();
            }

            $image->delete($this->clock->now());

            $this->images->delete($image);
            $this->eventBus->publishAll($image->releaseEvents());

            return $image->getFile()->getName();
        });

        // Après le commit seulement : une suppression annulée ne doit pas avoir perdu son fichier.
        $this->imageStorage->remove($imageName);
    }
}
