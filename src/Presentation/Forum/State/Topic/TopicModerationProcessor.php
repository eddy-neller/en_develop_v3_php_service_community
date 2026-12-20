<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Topic;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\ModerateTopics\ModerateTopicsCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumTopicModerationResource;
use App\Presentation\Forum\Dto\Topic\TopicModerationInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class TopicModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumTopicModerationResource
    {
        if (!$data instanceof TopicModerationInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toModerationResource($this->commandBus->dispatch(new ModerateTopicsCommand(
            action: $data->action,
            topicIds: array_values($data->topics),
        )));
    }
}
