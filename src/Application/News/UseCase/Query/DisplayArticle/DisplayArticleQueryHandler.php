<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayArticle;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;

final readonly class DisplayArticleQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $repository,
        private NewsAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayArticleQuery $query): ArticleItem
    {
        $article = $this->repository->findById(ArticleId::fromString($query->articleId));

        $viewer = null !== $query->viewerId ? AuthorId::fromString($query->viewerId) : null;

        if (!$article instanceof Article || !$article->isVisibleTo($viewer, $query->includeUnpublished)) {
            throw new ArticleNotFoundException();
        }

        $authorId = $article->getAuthorId();

        return ArticleItem::fromArticle($article, $authorId instanceof AuthorId ? $this->authors->findByIds([$authorId]) : []);
    }
}
