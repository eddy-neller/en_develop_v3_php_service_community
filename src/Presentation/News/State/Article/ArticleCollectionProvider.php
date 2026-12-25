<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Article;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\News\UseCase\Query\DisplayListArticle\DisplayListArticleQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\News\ApiResource\ArticleResource;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use App\Presentation\Shared\State\RequestLocaleTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Une seule URL pour tous : un visiteur n'y voit que les articles publiés, un auteur y voit en plus
 * ses articles en attente, l'administrateur les voit tous. `published` et `q` (titre,
 * contenu, pseudo de l'auteur) filtrent ce que chacun voit.
 */
final readonly class ArticleCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;
    use RequestLocaleTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    /**
     * @return list<ArticleResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListArticleQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListArticleQuery::SORT_FIELDS),
            published: $this->normalizePublished($filters['published'] ?? null),
            viewerId: $this->reader->userAccountId(),
            includeUnpublished: $this->reader->isAdministrator(),
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        $locale = $this->requestLocale($context);
        $items = [];
        foreach ($output->items as $article) {
            $items[] = $this->presenter->toArticleResource($article, $locale);
        }

        return $items;
    }

    /**
     * `true`/`false`/`1`/`0` ; toute autre valeur revient à ne pas filtrer.
     */
    private function normalizePublished(mixed $value): ?bool
    {
        if (!is_string($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
