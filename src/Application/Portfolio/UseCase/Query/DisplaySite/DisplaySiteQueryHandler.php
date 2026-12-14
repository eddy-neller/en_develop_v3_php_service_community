<?php

declare(strict_types=1);

namespace App\Application\Portfolio\UseCase\Query\DisplaySite;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;

final readonly class DisplaySiteQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private SiteRepositoryInterface $repository,
        private SiteImageUrlResolverInterface $imageUrlResolver,
    ) {
    }

    public function handle(DisplaySiteQuery $query): SiteItem
    {
        $site = $this->repository->findById(SiteId::fromString($query->siteId));

        if (!$site instanceof Site || !$site->isVisibleTo($query->includeUnpublished)) {
            throw new SiteNotFoundException();
        }

        return SiteItem::fromSite($site, $this->imageUrlResolver->resolve($site->getImageName()));
    }
}
