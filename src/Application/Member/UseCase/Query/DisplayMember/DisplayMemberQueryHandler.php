<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Query\DisplayMember;

use App\Application\Member\Port\MemberForumPostCountReaderInterface;
use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Shared\CQRS\Query\QueryHandlerInterface;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;

/**
 * Inconnu et supprimé répondent pareil : 404. Un compte qui vient de s'inscrire et dont le fait n'a
 * pas encore traversé le bus est « inconnu » quelques secondes (décision du 2026-12-15 : pas de
 * création à la volée depuis le JWT, le bus reste la seule source des membres).
 */
final readonly class DisplayMemberQueryHandler implements QueryHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private MemberForumPostCountReaderInterface $forumPostCounts,
    ) {
    }

    public function handle(DisplayMemberQuery $query): MemberItem
    {
        $userAccountId = UserAccountId::fromString($query->userAccountId);
        $member = $this->repository->findByUserAccountId($userAccountId);

        if (!$member instanceof Member || $member->isDeleted()) {
            throw new MemberNotFoundException();
        }

        $forumPostCount = $this->forumPostCounts->countByMembers([$userAccountId])[$userAccountId->toString()] ?? 0;

        return MemberItem::fromMember($member, $forumPostCount);
    }
}
