<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\DeleteComment;

use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentId;

/**
 * Le nombre de commentaires de l'article est corrigé par le repository, dans la même transaction.
 */
final readonly class DeleteCommentCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CommentRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteCommentCommand $command): void
    {
        $commentId = CommentId::fromString($command->commentId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;

        $this->transactional->transactional(function () use ($commentId, $editorId, $command): void {
            $comment = $this->repository->findById($commentId);

            if (!$comment instanceof Comment) {
                throw new CommentNotFoundException();
            }

            $comment->assertEditableBy($editorId, $command->isModerator);
            $comment->delete($this->clock->now());

            $this->repository->delete($comment);
            $this->eventBus->publishAll($comment->releaseEvents());
        });
    }
}
