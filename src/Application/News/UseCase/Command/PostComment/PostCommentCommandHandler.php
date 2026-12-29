<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Command\PostComment;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\CommentItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\DeletedAuthorException;
use App\Domain\News\Model\Article;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentContent;

/**
 * Un commentaire ne s'écrit que sous un article publié (`Article::assertOpenForComments()`). Le
 * nombre de commentaires de l'article est corrigé par le repository, dans la même transaction.
 *
 * L'existence du compte n'est pas vérifiée : il vit chez `service_identity`, et le membre qui vient
 * de s'inscrire peut commenter avant que son inscription soit arrivée ici par le bus. Un auteur
 * supprimé, lui, est refusé : son jeton survit quelques minutes à son compte.
 */
final readonly class PostCommentCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $articles,
        private CommentRepositoryInterface $comments,
        private NewsAuthorDirectoryInterface $authors,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(PostCommentCommand $command): CommentItem
    {
        $articleId = ArticleId::fromString($command->articleId);
        $authorId = AuthorId::fromString($command->authorId);
        $content = CommentContent::fromString($command->content);

        $comment = $this->transactional->transactional(function () use ($articleId, $authorId, $content): Comment {
            if ($this->authors->isDeleted($authorId)) {
                throw DeletedAuthorException::create();
            }

            $article = $this->articles->findById($articleId);

            if (!$article instanceof Article) {
                throw new ArticleNotFoundException();
            }

            $article->assertOpenForComments();

            $comment = Comment::post(
                id: $this->comments->nextIdentity(),
                articleId: $articleId,
                authorId: $authorId,
                content: $content,
                now: $this->clock->now(),
            );

            $this->comments->add($comment);
            $this->eventBus->publishAll($comment->releaseEvents());

            return $comment;
        });

        return CommentItem::fromComment($comment, $this->authors->findByIds([$authorId]));
    }
}
