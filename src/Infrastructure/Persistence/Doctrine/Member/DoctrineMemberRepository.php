<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Member;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;

final readonly class DoctrineMemberRepository implements MemberRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private MemberMapper $mapper,
    ) {
    }

    public function findByUserAccountId(UserAccountId $userAccountId): ?Member
    {
        $entity = $this->em->find(MemberEntity::class, $userAccountId->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function add(Member $member): void
    {
        $this->em->persist($this->mapper->toDoctrine($member));
        $this->em->flush();
    }

    public function save(Member $member): void
    {
        $entity = $this->em->find(MemberEntity::class, $member->getUserAccountId()->toString());

        // Un membre n'est jamais retiré de la table : `save()` sans ligne est un bug d'appelant.
        if (null === $entity) {
            throw new LogicException(sprintf('Member %s cannot be saved: it was never added.', $member->getUserAccountId()));
        }

        $this->mapper->toDoctrine($member, $entity);
        $this->em->flush();
    }
}
