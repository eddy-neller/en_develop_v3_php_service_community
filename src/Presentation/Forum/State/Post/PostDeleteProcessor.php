<?php

declare(strict_types=1);

namespace App\Presentation\Forum\State\Post;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Forum\UseCase\Command\DeletePost\DeletePostCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Forum\Security\ForumReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class PostDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ForumReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $postId = $uriVariables['id'] ?? null;

        if (!is_string($postId) || '' === $postId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeletePostCommand(
            postId: $postId,
            editorId: $this->reader->userAccountId(),
            isModerator: $this->reader->isModerator(),
        ));
    }
}
