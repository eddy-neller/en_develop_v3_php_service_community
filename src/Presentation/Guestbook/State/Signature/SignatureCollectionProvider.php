<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\State\Signature;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Guestbook\UseCase\Query\DisplayListSignature\DisplayListSignatureQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Guestbook\ApiResource\SignatureResource;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Shared\State\CollectionParameterNormalizerTrait;
use Symfony\Component\HttpFoundation\Request;

final readonly class SignatureCollectionProvider implements ProviderInterface
{
    use CollectionParameterNormalizerTrait;

    public function __construct(
        private QueryBusInterface $queryBus,
        private SignatureResourcePresenter $presenter,
    ) {
    }

    /**
     * @return list<SignatureResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = $context['filters'] ?? [];
        if (!is_array($filters)) {
            $filters = [];
        }

        $search = $filters['q'] ?? null;

        $output = $this->queryBus->dispatch(new DisplayListSignatureQuery(
            page: $this->normalizePaginationParameter($filters['page'] ?? null),
            itemsPerPage: $this->normalizePaginationParameter($filters['itemsPerPage'] ?? null),
            orderBy: $this->normalizeOrderBy($filters['order'] ?? null, DisplayListSignatureQuery::SORT_FIELDS),
            search: is_string($search) ? $search : null,
        ));

        $request = $context['request'] ?? null;
        if ($request instanceof Request) {
            $request->attributes->set('_total_items', $output->totalItems);
            $request->attributes->set('_total_pages', $output->totalPages);
        }

        $items = [];
        foreach ($output->items as $signature) {
            $items[] = $this->presenter->toResource($signature);
        }

        return $items;
    }
}
