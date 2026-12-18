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
use App\Domain\Gallery\ValueObject\ImageOwnerId;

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
        $editorId = null !== $command->editorId ? ImageOwnerId::fromString($command->editorId) : null;

        $imageName = $this->transactional->transactional(function () use ($command, $imageId, $editorId): string {
            $image = $this->images->findById($imageId);

            if (!$image instanceof Image) {
                throw new ImageNotFoundException();
            }

            $image->assertEditableBy($editorId, $command->isAdministrator);
            $image->delete($this->clock->now());

            $this->images->delete($image);
            $this->eventBus->publishAll($image->releaseEvents());

            return $image->getFile()->getName();
        });

        // Après le commit seulement : une suppression annulée ne doit pas avoir perdu son fichier.
        $this->imageStorage->remove($imageName);
    }
}
