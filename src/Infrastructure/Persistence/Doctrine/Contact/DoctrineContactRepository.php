<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Contact;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * L'API en_develop_v2 vérifiait par des lectures qu'aucune demande ne liait déjà deux membres, sans
 * rien verrouiller : deux demandes croisées passaient toutes les deux. Ici, un verrou consultatif par
 * membre (`lockMembers()`) range les écritures l'une derrière l'autre, et l'index unique de la paire
 * (`ContactPairUniq`) arrête ce qui passerait encore.
 */
final readonly class DoctrineContactRepository implements ContactRepositoryInterface
{
    private const string LOCK_PREFIX = 'community-contact-';

    public function __construct(
        private EntityManagerInterface $em,
        private ContactMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): ContactId
    {
        return ContactId::fromString($this->uuidGenerator->generate());
    }

    /**
     * `pg_advisory_xact_lock`, relâché au commit ou au rollback. Les deux verrous se prennent dans un
     * ordre fixe, celui des identifiants : deux demandes croisées qui les prendraient chacune dans
     * son ordre s'interbloqueraient, et PostgreSQL ferait échouer l'une des deux.
     */
    public function lockMembers(MemberId $first, MemberId $second): void
    {
        $ids = array_unique([$first->toString(), $second->toString()]);
        sort($ids);

        foreach ($ids as $id) {
            $this->em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(hashtext(:lock))', ['lock' => self::LOCK_PREFIX . $id]);
        }
    }

    public function findById(ContactId $id): ?Contact
    {
        $entity = $this->em->find(ContactEntity::class, $id->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function findByIdForUpdate(ContactId $id): ?Contact
    {
        $entity = $this->em->find(ContactEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return $entity instanceof ContactEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function findBetween(MemberId $first, MemberId $second): ?Contact
    {
        $entity = $this->em->createQueryBuilder()
            ->select('c')
            ->from(ContactEntity::class, 'c')
            ->where('(c.requesterId = :first AND c.recipientId = :second) OR (c.requesterId = :second AND c.recipientId = :first)')
            ->setParameter('first', $first->toString())
            ->setParameter('second', $second->toString())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $entity instanceof ContactEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function countAcceptedOf(MemberId $member): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(ContactEntity::class, 'c')
            ->where('c.requesterId = :member OR c.recipientId = :member')
            ->andWhere('c.status = :accepted')
            ->setParameter('member', $member->toString())
            ->setParameter('accepted', ContactStatus::Accepted->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countUnacceptedSentBy(MemberId $member): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(ContactEntity::class, 'c')
            ->where('c.requesterId = :member')
            ->andWhere('c.status != :accepted')
            ->setParameter('member', $member->toString())
            ->setParameter('accepted', ContactStatus::Accepted->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPendingReceivedBy(MemberId $member): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(ContactEntity::class, 'c')
            ->where('c.recipientId = :member')
            ->andWhere('c.status = :asked')
            ->setParameter('member', $member->toString())
            ->setParameter('asked', ContactStatus::Asked->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function listAcceptedOf(MemberId $member, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('c')
            ->from(ContactEntity::class, 'c')
            ->where('c.requesterId = :member OR c.recipientId = :member')
            ->andWhere('c.status = :accepted')
            ->setParameter('member', $member->toString())
            ->setParameter('accepted', ContactStatus::Accepted->value);

        // Une demande acceptée ne change plus : sa date de mise à jour est celle de l'acceptation,
        // celle que la carte d'un contact affiche (« Depuis »).
        return $this->paginate($qb, $page, $itemsPerPage, 'updatedAt');
    }

    public function listReceivedBy(MemberId $member, array $statuses, int $page, int $itemsPerPage): array
    {
        return $this->paginate($this->listBy('recipientId', $member, $statuses), $page, $itemsPerPage);
    }

    public function listSentBy(MemberId $member, array $statuses, int $page, int $itemsPerPage): array
    {
        return $this->paginate($this->listBy('requesterId', $member, $statuses), $page, $itemsPerPage);
    }

    public function findInvolving(MemberId $member): array
    {
        /** @var list<ContactEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('c')
            ->from(ContactEntity::class, 'c')
            ->where('c.requesterId = :member OR c.recipientId = :member')
            ->setParameter('member', $member->toString())
            ->orderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map($this->mapper->toDomain(...), $entities);
    }

    public function add(Contact $contact): void
    {
        $this->em->persist($this->mapper->toDoctrine($contact));

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw ContactAlreadyExistsException::concurrent($exception);
        }
    }

    public function save(Contact $contact): void
    {
        $entity = $this->em->find(ContactEntity::class, $contact->getId()->toString());

        if (null === $entity) {
            throw new ContactNotFoundException();
        }

        $this->mapper->toDoctrine($contact, $entity);
        $this->em->flush();
    }

    public function delete(Contact $contact): void
    {
        $entity = $this->em->find(ContactEntity::class, $contact->getId()->toString());

        if (null === $entity) {
            return;
        }

        $this->em->remove($entity);
        $this->em->flush();
    }

    /**
     * @param list<ContactStatus> $statuses
     */
    private function listBy(string $side, MemberId $member, array $statuses): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->select('c')
            ->from(ContactEntity::class, 'c')
            ->where(sprintf('c.%s = :member', $side))
            ->setParameter('member', $member->toString());

        if ([] !== $statuses) {
            $qb->andWhere('c.status IN (:statuses)')
                ->setParameter('statuses', array_map(static fn (ContactStatus $status): string => $status->value, $statuses));
        }

        return $qb;
    }

    /**
     * @return array{items: list<Contact>, totalItems: int, totalPages: int}
     */
    private function paginate(QueryBuilder $qb, int $page, int $itemsPerPage, string $newestFirstBy = 'createdAt'): array
    {
        $qb->orderBy('c.' . $newestFirstBy, 'DESC')
            // Départage des demandes datées de la même seconde : sans clé totale, l'une pourrait
            // apparaître sur deux pages.
            ->addOrderBy('c.id', 'DESC')
            ->setFirstResult(max(0, ($page - 1) * $itemsPerPage))
            ->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof ContactEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }
}
