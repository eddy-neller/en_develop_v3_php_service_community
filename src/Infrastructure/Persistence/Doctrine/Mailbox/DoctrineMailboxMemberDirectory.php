<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mailbox;

use App\Application\Mailbox\Port\MailboxMemberDirectoryInterface;
use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lit les membres dans la table `member`, en une requête par page : c'est la même base, celle du
 * service, et aucun module ne possède l'autre. Un membre supprimé (pierre tombale) n'est plus
 * personne : on ne lui écrit plus, et ses messages restent sans auteur.
 */
final readonly class DoctrineMailboxMemberDirectory implements MailboxMemberDirectoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function findByIds(array $memberIds): array
    {
        $ids = array_values(array_unique(array_map(static fn (MemberId $id): string => $id->toString(), $memberIds)));

        if ([] === $ids) {
            return [];
        }

        /** @var list<MemberEntity> $members */
        $members = $this->em->createQueryBuilder()
            ->select('m')
            ->from(MemberEntity::class, 'm')
            ->where('m.userAccountId IN (:ids)')
            ->andWhere('m.status = :active')
            ->setParameter('ids', $ids)
            ->setParameter('active', MemberStatus::Active->value)
            ->getQuery()
            ->getResult();

        $found = [];

        foreach ($members as $member) {
            $userAccountId = $member->getUserAccountId()->toString();
            $found[$userAccountId] = new MailboxMember($userAccountId, $member->getUsername());
        }

        return $found;
    }

    public function isDeleted(MemberId $memberId): bool
    {
        return 0 < (int) $this->em->createQueryBuilder()
            ->select('COUNT(m.userAccountId)')
            ->from(MemberEntity::class, 'm')
            ->where('m.userAccountId = :id')
            ->andWhere('m.status = :deleted')
            ->setParameter('id', $memberId->toString())
            ->setParameter('deleted', MemberStatus::Deleted->value)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
