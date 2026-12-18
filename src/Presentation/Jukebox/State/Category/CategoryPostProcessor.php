<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Jukebox\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Jukebox\ApiResource\JukeboxCategoryResource;
use App\Presentation\Jukebox\Dto\Category\CategoryPostInput;
use App\Presentation\Jukebox\Presenter\JukeboxResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CategoryPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private JukeboxResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JukeboxCategoryResource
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
