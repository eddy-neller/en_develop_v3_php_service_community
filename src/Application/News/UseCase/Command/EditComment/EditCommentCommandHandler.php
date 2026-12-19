<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\EditComment;

use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\CommentItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;
use App\Domain\News\ValueObject\CommentId;

final readonly class EditCommentCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private CommentRepositoryInterface $repository,
        private NewsAuthorDirectoryInterface $authors,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(EditCommentCommand $command): CommentItem
    {
        $commentId = CommentId::fromString($command->commentId);
        $editorId = null !== $command->editorId ? AuthorId::fromString($command->editorId) : null;
        $content = CommentContent::fromString($command->content);

        $comment = $this->transactional->transactional(function () use ($commentId, $editorId, $content, $command): Comment {
            $comment = $this->repository->findById($commentId);

            if (!$comment instanceof Comment) {
                throw new CommentNotFoundException();
            }

            $comment->assertEditableBy($editorId, $command->isModerator);
            $comment->edit($content, $this->clock->now());

            $this->repository->save($comment);
            $this->eventBus->publishAll($comment->releaseEvents());

            return $comment;
        });

        $authorId = $comment->getAuthorId();

        return CommentItem::fromComment($comment, $authorId instanceof AuthorId ? $this->authors->findByIds([$authorId]) : []);
    }
}
