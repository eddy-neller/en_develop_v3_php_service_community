<?php

declare(strict_types=1);

namespace App\Application\Partner\UseCase\Query\DisplayPartner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;

final readonly class DisplayPartnerQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private PartnerRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayPartnerQuery $query): PartnerItem
    {
        $partner = $this->repository->findById(PartnerId::fromString($query->partnerId));

        $viewer = null !== $query->viewerId ? PartnerOwnerId::fromString($query->viewerId) : null;

        if (!$partner instanceof Partner || !$partner->isVisibleTo($viewer, $query->includeUnpublished)) {
            throw new PartnerNotFoundException();
        }

        return PartnerItem::fromPartner($partner);
    }
}
