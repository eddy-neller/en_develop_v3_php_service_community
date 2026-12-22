<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Query\DisplayListMember;

use App\Application\Member\Port\MemberForumPostCountReaderInterface;
use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Member\ReadModel\MemberList;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Application\Shared\ReadModel\Pagination;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;

/**
 * La liste des membres, pour l'administration, qu'elle évite de passer par identity pour retrouver
 * un membre ; et l'annuaire des membres, où celui qui le consulte ne se voit pas. Une recherche
 * vide ou faite d'espaces ne filtre pas.
 */
final readonly class DisplayListMemberQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private MemberForumPostCountReaderInterface $forumPostCounts,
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
            excluding: null !== $query->excludedUserAccountId ? UserAccountId::fromString($query->excludedUserAccountId) : null,
        );

        // Les compteurs de toute la page en une lecture.
        $forumPostCounts = $this->forumPostCounts->countByMembers(
            array_map(static fn (Member $member): UserAccountId => $member->getUserAccountId(), $result['items']),
        );

        return new MemberList(
            items: array_map(
                static fn (Member $member): MemberItem => MemberItem::fromMember(
                    $member,
                    $forumPostCounts[$member->getUserAccountId()->toString()] ?? 0,
                ),
                $result['items'],
            ),
            totalItems: $result['totalItems'],
            totalPages: $result['totalPages'],
        );
    }
}
