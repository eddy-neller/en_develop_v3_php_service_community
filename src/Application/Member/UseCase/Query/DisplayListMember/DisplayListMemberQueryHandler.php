<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Query\DisplayListMember;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Member\ReadModel\MemberList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;

/**
 * La liste des membres, pour l'administration : elle lui évite de passer par identity pour
 * retrouver un membre. Une recherche vide ou faite d'espaces ne filtre pas.
 */
final readonly class DisplayListMemberQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
    ) {
    }

    public function handle(DisplayListMemberQuery $query): MemberList
    {
        // Par pseudo : c'est par lui qu'on cherche un membre.
        $orderBy = [] !== $query->orderBy ? $query->orderBy : ['username' => 'ASC'];
        $pagination = Pagination::fromRaw($query->page, $query->itemsPerPage);
        $search = null !== $query->search ? trim($query->search) : '';

        $result = $this->repository->list(
            search: '' !== $search ? $search : null,
            orderBy: $orderBy,
            page: $pagination->page,
            itemsPerPage: $pagination->itemsPerPage,
        );

        return new MemberList(
            items: array_map(MemberItem::fromMember(...), $result['items']),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
