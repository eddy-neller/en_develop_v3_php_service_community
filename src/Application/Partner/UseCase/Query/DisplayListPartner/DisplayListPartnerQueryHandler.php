<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Query\DisplayListPartner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Partner\ReadModel\PartnerList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Partner\ValueObject\PartnerOwnerId;

final readonly class DisplayListPartnerQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayListPartnerQuery $query): PartnerList
    {
        // Les plus cliqués d'abord, comme dans l'API en_develop_v2.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['nbClic' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $search = trim($query->search ?? '');

        $result = $this->repository->list(
            viewer: null !== $query->viewerId ? PartnerOwnerId::fromString($query->viewerId) : null,
            canSeeUnpublished: $query->includeUnpublished,
            published: $query->published,
            search: '' !== $search ? $search : null,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new PartnerList(
            items: array_map(
                PartnerItem::fromPartner(...),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
