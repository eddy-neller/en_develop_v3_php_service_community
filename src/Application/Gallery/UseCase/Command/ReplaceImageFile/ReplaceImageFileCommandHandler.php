<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\ReplaceImageFile;

use App\Application\Gallery\Port\GalleryImageStorageInterface;
use App\Application\Gallery\Port\GalleryImageValidatorInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use Exception;

/**
 * Même trajet que le dépôt : le nouveau fichier part dans le bucket avant la transaction, et en est
 * retiré si elle échoue — droit refusé compris. L'ancien n'est supprimé qu'une fois le changement
 * validé.
 */
final readonly class ReplaceImageFileCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
        private GalleryImageValidatorInterface $imageValidator,
        private GalleryImageStorageInterface $imageStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ReplaceImageFileCommand $command): ImageItem
    {
        $imageId = ImageId::fromString($command->imageId);
        $editorId = null !== $command->editorId ? ImageOwnerId::fromString($command->editorId) : null;
        $dimensions = $this->imageValidator->validate($command->imageFile);
        $weight = $command->imageFile->getSize();
        $imageName = $this->imageStorage->store($command->imageFile);

        try {
            $replacement = $this->transactional->transactional(
                function () use ($command, $imageId, $editorId, $dimensions, $weight, $imageName): array {
                    $image = $this->images->findById($imageId);

                    if (!$image instanceof Image) {
                        throw new ImageNotFoundException();
                    }

                    $image->assertEditableBy($editorId, $command->isAdministrator);
                    $previousImageName = $image->getFile()->getName();
                    $image->replaceFile(ImageFile::of($imageName, $dimensions['width'], $dimensions['height'], $weight), $this->clock->now());
                    $this->images->save($image);
                    $this->eventBus->publishAll($image->releaseEvents());

                    return ['previousImageName' => $previousImageName, 'image' => $image];
                },
            );
        } catch (Exception $exception) {
            $this->imageStorage->remove($imageName);

            throw $exception;
        }

        $this->imageStorage->remove($replacement['previousImageName']);

        return ImageItem::fromImage($replacement['image']);
    }
}
