<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayReceivedContactCount;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\ReadModel\ContactCount;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Contact\ValueObject\MemberId;

final readonly class DisplayReceivedContactCountQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private ContactRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayReceivedContactCountQuery $query): ContactCount
    {
        return new ContactCount($this->repository->countPendingReceivedBy(MemberId::fromString($query->memberId)));
    }
}
