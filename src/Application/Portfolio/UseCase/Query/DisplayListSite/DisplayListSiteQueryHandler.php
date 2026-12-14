<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Query\DisplayListSite;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Portfolio\ReadModel\SiteList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Portfolio\Model\Site;

final readonly class DisplayListSiteQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private SiteImageUrlResolverInterface $imageUrlResolver,
    ) {
    }

    public function handle(DisplayListSiteQuery $query): SiteList
    {
        // Les plus récents d'abord, comme dans l'API en_develop_v2.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['date' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $result = $this->repository->list(
            // Un visiteur ne voit que les sites publiés, quel que soit le filtre qu'il envoie.
            published: $query->includeUnpublished ? $query->published : true,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new SiteList(
            items: array_map(
                fn (Site $site): SiteItem => SiteItem::fromSite($site, $this->imageUrlResolver->resolve($site->getImageName())),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
