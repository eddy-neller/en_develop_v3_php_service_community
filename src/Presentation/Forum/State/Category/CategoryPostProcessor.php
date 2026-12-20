<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\CreateCategory\CreateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumCategoryResource;
use App\Presentation\Forum\Dto\Category\CategoryPostInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CategoryPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumCategoryResource
    {
        if (!$data instanceof CategoryPostInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toCategoryResource($this->commandBus->dispatch(new CreateCategoryCommand(
            name: $data->name,
            description: $data->description,
            parentId: $data->parentId,
            position: $data->position,
        )));
    }
}
