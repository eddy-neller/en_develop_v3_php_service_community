<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Category;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\UpdateCategory\UpdateCategoryCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumCategoryResource;
use App\Presentation\Forum\Dto\Category\CategoryPatchInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CategoryPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumCategoryResource
    {
        if (!$data instanceof CategoryPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $categoryId = $uriVariables['id'] ?? null;

        if (!is_string($categoryId) || '' === $categoryId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toCategoryResource($this->commandBus->dispatch(new UpdateCategoryCommand(
            categoryId: $categoryId,
            name: $data->name,
            changeDescription: $data->isDescriptionSent(),
            description: $data->getDescription(),
            changeParent: $data->isParentIdSent(),
            parentId: $data->getParentId(),
            position: $data->position,
        )));
    }
}
