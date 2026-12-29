<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Member;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Infrastructure\Persistence\Doctrine\SearchFilter;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use LogicException;

final readonly class DoctrineMemberRepository implements MemberRepositoryInterface
{
    /**
     * Champ exposé par l'API → expression de tri. Le pseudo se trie sans casse ni accents, comme il se
     * cherche : la base rangerait « zoe » et « Éric » après « Zack ».
     */
    private const array SORTABLE_FIELDS = [
        'username' => 'SEARCHABLE(m.username)',
        'createdAt' => 'm.createdAt',
    ];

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

    public function findByUserAccountIdForUpdate(UserAccountId $userAccountId): ?Member
    {
        $entity = $this->em->find(MemberEntity::class, $userAccountId->toString(), LockMode::PESSIMISTIC_WRITE);

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function list(?string $search, array $orderBy, int $page, int $itemsPerPage, ?UserAccountId $excluding = null): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('m')
            ->from(MemberEntity::class, 'm')
            ->where('m.status = :active')
            ->setParameter('active', MemberStatus::Active->value);

        if (null !== $search) {
            SearchFilter::apply($qb, $search, SearchFilter::text('m.username'));
        }

        if ($excluding instanceof UserAccountId) {
            $qb->andWhere('m.userAccountId <> :excluding')
                ->setParameter('excluding', $excluding->toString());
        }

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo (deux pseudos nuls, deux créations à la même seconde) : sans clé
        // totale, un membre pourrait apparaître sur deux pages et un autre sur aucune.
        $qb->addOrderBy('m.userAccountId', 'ASC');

        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof MemberEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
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
