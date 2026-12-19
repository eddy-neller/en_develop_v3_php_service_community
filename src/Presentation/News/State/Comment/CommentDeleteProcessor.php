<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Comment;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\DeleteComment\DeleteCommentCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class CommentDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private NewsReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $commentId = $uriVariables['id'] ?? null;

        if (!is_string($commentId) || '' === $commentId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteCommentCommand(
            commentId: $commentId,
            editorId: $this->reader->userAccountId(),
            isModerator: $this->reader->isModerator(),
        ));
    }
}
