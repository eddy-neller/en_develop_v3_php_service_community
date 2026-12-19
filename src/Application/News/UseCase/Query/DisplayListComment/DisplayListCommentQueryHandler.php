<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayListComment;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\CommentItem;
use App\Application\News\ReadModel\CommentList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Model\Article;
use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;

/**
 * Les commentaires d'un article, du plus ancien au plus récent. Sous un article que le lecteur ne
 * voit pas, il n'y a rien à lire : 404, comme pour l'article.
 */
final readonly class DisplayListCommentQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $articles,
        private CommentRepositoryInterface $comments,
        private NewsAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayListCommentQuery $query): CommentList
    {
        $articleId = ArticleId::fromString($query->articleId);
        $viewer = null !== $query->viewerId ? AuthorId::fromString($query->viewerId) : null;
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $article = $this->articles->findById($articleId);

        if (!$article instanceof Article || !$article->isVisibleTo($viewer, $query->includeUnpublished)) {
            throw new ArticleNotFoundException();
        }

        $result = $this->comments->listByArticle($articleId, $pagination->page, $pagination->itemsPerPage);

        $authorIds = [];
        foreach ($result['items'] as $comment) {
            $authorId = $comment->getAuthorId();

            if ($authorId instanceof AuthorId) {
                $authorIds[] = $authorId;
            }
        }

        $authors = $this->authors->findByIds($authorIds);

        return new CommentList(
            items: array_map(
                static fn (Comment $comment): CommentItem => CommentItem::fromComment($comment, $authors),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
