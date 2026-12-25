<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\State\Site;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Portfolio\UseCase\Query\DisplayListSite\DisplayListSiteQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Portfolio\ApiResource\SiteResource;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use App\Presentation\Shared\State\RequestLocaleTrait;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

/**
 * Une seule URL pour tous : un visiteur n'y voit que les sites publiés, un administrateur les voit
 * tous et peut filtrer sur `published`. `q` cherche dans ses textes, pour l'un
 * comme pour l'autre.
 */
final readonly class SiteCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;
    use RequestLocaleTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private SiteResourcePresenter $presenter,
        private Security $security,
    ) {
    }

    /**
     * @return list<SiteResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListSiteQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListSiteQuery::SORT_FIELDS),
            published: $this->normalizePublished($filters['published'] ?? null),
            includeUnpublished: $this->security->isGranted('ROLE_ADMIN'),
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        $locale = $this->requestLocale($context);
        $items = [];
        foreach ($output->items as $site) {
            $items[] = $this->presenter->toResource($site, $locale);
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
