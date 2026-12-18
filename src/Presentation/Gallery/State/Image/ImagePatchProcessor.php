<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Gallery\UseCase\Command\MoveImage\MoveImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryImageResource;
use App\Presentation\Gallery\Dto\Image\ImagePatchInput;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Gallery\Security\GalleryReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ImagePatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private GalleryResourcePresenter $presenter,
        private GalleryReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GalleryImageResource
    {
        if (!$data instanceof ImagePatchInput || null === $data->categoryId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $imageId = $uriVariables['id'] ?? null;

        if (!is_string($imageId) || '' === $imageId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toImageResource($this->commandBus->dispatch(new MoveImageCommand(
            imageId: $imageId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
            categoryId: $data->categoryId,
        )));
    }
}
