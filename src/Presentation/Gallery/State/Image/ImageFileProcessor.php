<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Gallery\UseCase\Command\ReplaceImageFile\ReplaceImageFileCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryImageResource;
use App\Presentation\Gallery\Dto\Image\ImageFileInput;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Gallery\Security\GalleryReader;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ImageFileProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private GalleryResourcePresenter $presenter,
        private GalleryReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GalleryImageResource
    {
        if (!$data instanceof ImageFileInput || !$data->imageFile instanceof UploadedFile) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $imageId = $uriVariables['id'] ?? null;

        if (!is_string($imageId) || '' === $imageId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toImageResource($this->commandBus->dispatch(new ReplaceImageFileCommand(
            imageId: $imageId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
            imageFile: new SymfonyFileAdapter($data->imageFile),
        )));
    }
}
