<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Topic;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\MoveTopic\MoveTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumTopicResource;
use App\Presentation\Forum\Dto\Topic\TopicMoveInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class TopicMoveProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumTopicResource
    {
        if (!$data instanceof TopicMoveInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $topicId = $uriVariables['id'] ?? null;

        if (!is_string($topicId) || '' === $topicId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toTopicResource($this->commandBus->dispatch(new MoveTopicCommand($topicId, $data->categoryId)));
    }
}
