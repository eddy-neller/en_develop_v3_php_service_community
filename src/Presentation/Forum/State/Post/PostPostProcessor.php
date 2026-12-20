<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Post;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\ReplyToTopic\ReplyToTopicCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\ApiResource\ForumPostResource;
use App\Presentation\Forum\Dto\Post\PostPostInput;
use App\Presentation\Forum\Presenter\ForumResourcePresenter;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

/**
 * L'auteur est celui qui écrit, quel que soit le corps envoyé.
 */
final readonly class PostPostProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumResourcePresenter $presenter,
        private ForumReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ForumPostResource
    {
        $authorId = $this->reader->userAccountId();

        if (!$data instanceof PostPostInput || null === $authorId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toPostResource($this->commandBus->dispatch(new ReplyToTopicCommand(
            topicId: $data->topicId,
            authorId: $authorId,
            content: $data->content,
        )));
    }
}
