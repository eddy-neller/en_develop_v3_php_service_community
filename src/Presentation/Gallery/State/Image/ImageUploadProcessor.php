<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Gallery\UseCase\Command\UploadImage\UploadImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryImageResource;
use App\Presentation\Gallery\Dto\Image\ImageUploadInput;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ImageUploadProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private GalleryResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GalleryImageResource
    {
        if (!$data instanceof ImageUploadInput || !$data->imageFile instanceof UploadedFile || null === $data->categoryId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toImageResource($this->commandBus->dispatch(new UploadImageCommand(
            categoryId: $data->categoryId,
            imageFile: new SymfonyFileAdapter($data->imageFile),
        )));
    }
}
