<?php

declare(strict_types=1);

namespace App\Application\Gallery\UseCase\Command\MoveImage;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;

/**
 * Les deux compteurs (l'ancienne catégorie perd une image, la nouvelle en gagne une) bougent dans la
 * même transaction que l'image : `ImageRepositoryInterface::save()`.
 */
final readonly class MoveImageCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ImageRepositoryInterface $images,
        private CategoryRepositoryInterface $categories,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(MoveImageCommand $command): ImageItem
    {
        $imageId = ImageId::fromString($command->imageId);
        $editorId = null !== $command->editorId ? ImageOwnerId::fromString($command->editorId) : null;
        $categoryId = CategoryId::fromString($command->categoryId);

        $image = $this->transactional->transactional(function () use ($command, $imageId, $editorId, $categoryId): Image {
            $image = $this->images->findById($imageId);

            if (!$image instanceof Image) {
                throw new ImageNotFoundException();
            }

            $image->assertEditableBy($editorId, $command->isAdministrator);

            if (!$this->categories->findById($categoryId) instanceof Category) {
                throw new CategoryNotFoundException('The category does not exist.');
            }

            $image->moveTo($categoryId, $this->clock->now());
            $this->images->save($image);
            $this->eventBus->publishAll($image->releaseEvents());

            return $image;
        });

        return ImageItem::fromImage($image);
    }
}
