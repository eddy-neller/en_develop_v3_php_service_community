<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Gallery\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Gallery\ApiResource\GalleryCategoryResource;
use App\Presentation\Gallery\Dto\Category\CategoryPostInput;
use App\Presentation\Gallery\Presenter\GalleryResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CategoryPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private GalleryResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): GalleryCategoryResource
    {
        if (!$data instanceof CategoryPostInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toCategoryResource($this->commandBus->dispatch(new CreateCategoryCommand(
            title: $data->title,
            description: $data->description,
            parentId: $data->parentId,
        )));
    }
}
