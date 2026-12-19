<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayComment;

use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\CommentItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\News\Exception\CommentNotFoundException;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentId;

final readonly class DisplayCommentQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private CommentRepositoryInterface $repository,
        private NewsAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayCommentQuery $query): CommentItem
    {
        $comment = $this->repository->findById(CommentId::fromString($query->commentId));

        if (!$comment instanceof Comment) {
            throw new CommentNotFoundException();
        }

        $comment->assertEditableBy(
            null !== $query->viewerId ? AuthorId::fromString($query->viewerId) : null,
            $query->isModerator,
        );

        $authorId = $comment->getAuthorId();

        return CommentItem::fromComment($comment, $authorId instanceof AuthorId ? $this->authors->findByIds([$authorId]) : []);
    }
}
