<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Contact;

use App\Application\Contact\Port\ContactMemberDirectoryInterface;
use App\Application\Contact\ReadModel\ContactMember;
use App\Domain\Contact\ValueObject\MemberId;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lit les membres dans la table `member`, en une requête par page : c'est la même base, celle du
 * service, et aucun module ne possède l'autre. Un membre supprimé (pierre tombale) n'est plus
 * personne : ses demandes partent avec son compte.
 */
final readonly class DoctrineContactMemberDirectory implements ContactMemberDirectoryInterface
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
            $found[$userAccountId] = new ContactMember($userAccountId, $member->getUsername());
        }

        return $found;
    }
}
