<?php

declare(strict_types=1);

namespace App\Presentation\Partner\State\Partner;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Partner\UseCase\Query\DisplayListPartner\DisplayListPartnerQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Partner\ApiResource\PartnerResource;
use App\Presentation\Partner\Presenter\PartnerResourcePresenter;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use App\Presentation\Shared\State\RequestLocaleTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Une seule URL pour tous : un visiteur n'y voit que les partenaires publiés, un membre y voit en
 * plus ceux qu'il a proposés, un administrateur les voit tous. `published` et `q`
 * (titre, description, url et, pour l'administrateur, pseudo du propriétaire) filtrent ce que
 * chacun voit.
 */
final readonly class PartnerCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;
    use RequestLocaleTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private PartnerResourcePresenter $presenter,
        private PartnerReader $reader,
    ) {
    }

    /**
     * @return list<PartnerResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListPartnerQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListPartnerQuery::SORT_FIELDS),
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
        foreach ($output->items as $partner) {
            $items[] = $this->presenter->toResource($partner, $locale);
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
