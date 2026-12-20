<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Topic;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\UpdateTopic\UpdateTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumTopicResource;
use App\Presentation\Forum\Dto\Topic\TopicPatchInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class TopicPatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
        private ForumReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumTopicResource
    {
        if (!$data instanceof TopicPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $topicId = $uriVariables['id'] ?? null;

        if (!is_string($topicId) || '' === $topicId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toTopicResource($this->commandBus->dispatch(new UpdateTopicCommand(
            topicId: $topicId,
            editorId: $this->reader->userAccountId(),
            isModerator: $this->reader->isModerator(),
            title: $data->title,
            content: $data->content,
        )));
    }
}
