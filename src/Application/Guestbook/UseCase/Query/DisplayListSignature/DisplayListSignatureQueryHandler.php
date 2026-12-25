<?php

declare(strict_types=1);

namespace App\Application\Guestbook\UseCase\Query\DisplayListSignature;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\ReadModel\SignatureItem;
use App\Application\Guestbook\ReadModel\SignatureList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Guestbook\Model\Signature;

final readonly class DisplayListSignatureQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private SignatureRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayListSignatureQuery $query): SignatureList
    {
        // Les plus récentes d'abord : c'est l'ordre d'un livre d'or.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['createdAt' => 'DESC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);

        $search = trim($query->search ?? '');

        $result = $this->repository->list(
            search: '' !== $search ? $search : null,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new SignatureList(
            items: array_map(static fn (Signature $signature): SignatureItem => SignatureItem::fromSignature($signature), $result['items']),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
