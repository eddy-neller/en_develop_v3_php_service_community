<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Gallery\UseCase\Command\DeleteImage\DeleteImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\Security\GalleryReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ImageDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private GalleryReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $imageId = $uriVariables['id'] ?? null;

        if (!is_string($imageId) || '' === $imageId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteImageCommand(
            imageId: $imageId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
        ));
    }
}
