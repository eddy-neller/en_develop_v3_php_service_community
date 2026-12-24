<?php

declare(strict_types=1);

namespace App\Application\News\UseCase\Query\DisplayListArticle;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\NewsAuthorDirectoryInterface;
use App\Application\News\ReadModel\ArticleItem;
use App\Application\News\ReadModel\ArticleList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\AuthorId;

final readonly class DisplayListArticleQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ArticleRepositoryInterface $repository,
        private NewsAuthorDirectoryInterface $authors,
    ) {
    }

    public function handle(DisplayListArticleQuery $query): ArticleList
    {
        // Les plus récents d'abord, comme dans l'API en_develop_v2.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['createdAt' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $search = trim($query->search ?? '');

        $result = $this->repository->list(
            viewer: null !== $query->viewerId ? AuthorId::fromString($query->viewerId) : null,
            canSeeUnpublished: $query->includeUnpublished,
            published: $query->published,
            search: '' !== $search ? $search : null,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        $authorIds = [];
        foreach ($result['items'] as $article) {
            $authorId = $article->getAuthorId();

            if ($authorId instanceof AuthorId) {
                $authorIds[] = $authorId;
            }
        }

        $authors = $this->authors->findByIds($authorIds);

        return new ArticleList(
            items: array_map(
                static fn (Article $article): ArticleItem => ArticleItem::fromArticle($article, $authors),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
