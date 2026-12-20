<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Topic;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\OpenTopic\OpenTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumTopicResource;
use App\Presentation\Forum\Dto\Topic\TopicPostInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * L'auteur est celui qui écrit, quel que soit le corps envoyé.
 */
final readonly class TopicPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
        private ForumReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumTopicResource
    {
        $authorId = $this->reader->userAccountId();

        if (!$data instanceof TopicPostInput || null === $authorId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toTopicResource($this->commandBus->dispatch(new OpenTopicCommand(
            categoryId: $data->categoryId,
            authorId: $authorId,
            title: $data->title,
            content: $data->content,
        )));
    }
}
