<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mailbox;

use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * L'API en_develop_v2 comptait la boîte d'un destinataire sans rien verrouiller : deux messages
 * simultanés pouvaient la faire déborder. Ici, un verrou consultatif par boîte (`lockMailboxes()`)
 * range les envois l'un derrière l'autre.
 */
final readonly class DoctrineReceivedMessageRepository implements ReceivedMessageRepositoryInterface
{
    private const string LOCK_PREFIX = 'community-mailbox-';

    public function __construct(
        private EntityManagerInterface $em,
        private MailboxMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): ReceivedMessageId
    {
        return ReceivedMessageId::fromString($this->uuidGenerator->generate());
    }

    /**
     * `pg_advisory_xact_lock`, relâché au commit ou au rollback. Les verrous se prennent dans l'ordre
     * des identifiants : deux envois aux mêmes destinataires, chacun dans son ordre,
     * s'interbloqueraient, et PostgreSQL ferait échouer l'un des deux.
     */
    public function lockMailboxes(array $recipients): void
    {
        $ids = array_values(array_unique(array_map(static fn (MemberId $id): string => $id->toString(), $recipients)));
        sort($ids);

        foreach ($ids as $id) {
            $this->em->getConnection()->executeQuery('SELECT pg_advisory_xact_lock(hashtext(:lock))', ['lock' => self::LOCK_PREFIX . $id]);
        }
    }

    public function countIn(MemberId $recipient, array $states = []): int
    {
        $qb = $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(ReceivedMessageEntity::class, 'r')
            ->where('r.recipientId = :recipient')
            ->setParameter('recipient', $recipient->toString());

        if ([] !== $states) {
            $qb->andWhere('r.state IN (:states)')
                ->setParameter('states', array_map(static fn (ReceivedMessageState $state): string => $state->value, $states));
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function findById(ReceivedMessageId $id): ?ReceivedMessage
    {
        $entity = $this->em->find(ReceivedMessageEntity::class, $id->toString());

        return $entity instanceof ReceivedMessageEntity ? $this->mapper->receivedToDomain($entity) : null;
    }

    public function findByIdForUpdate(ReceivedMessageId $id): ?ReceivedMessage
    {
        $entity = $this->em->find(ReceivedMessageEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return $entity instanceof ReceivedMessageEntity ? $this->mapper->receivedToDomain($entity) : null;
    }

    public function findByIdsForUpdate(array $ids): array
    {
        $values = array_values(array_unique(array_map(static fn (ReceivedMessageId $id): string => $id->toString(), $ids)));

        if ([] === $values) {
            return [];
        }

        /** @var list<ReceivedMessageEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('r')
            ->from(ReceivedMessageEntity::class, 'r')
            ->where('r.id IN (:ids)')
            ->setParameter('ids', $values)
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        $found = [];

        foreach ($entities as $entity) {
            $found[$entity->getId()->toString()] = $this->mapper->receivedToDomain($entity);
        }

        return $found;
    }

    public function listIn(MemberId $recipient, array $states, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('r')
            ->from(ReceivedMessageEntity::class, 'r')
            ->where('r.recipientId = :recipient')
            ->setParameter('recipient', $recipient->toString());

        if ([] !== $states) {
            $qb->andWhere('r.state IN (:states)')
                ->setParameter('states', array_map(static fn (ReceivedMessageState $state): string => $state->value, $states));
        }

        $qb->orderBy('r.createdAt', 'DESC')
            // Départage des copies arrivées dans la même seconde : sans clé totale, l'une pourrait
            // apparaître sur deux pages.
            ->addOrderBy('r.id', 'DESC')
            ->setFirstResult(max(0, ($page - 1) * $itemsPerPage))
            ->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];

        foreach ($paginator as $entity) {
            if ($entity instanceof ReceivedMessageEntity) {
                $items[] = $this->mapper->receivedToDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function findAllIn(MemberId $recipient): array
    {
        /** @var list<ReceivedMessageEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('r')
            ->from(ReceivedMessageEntity::class, 'r')
            ->where('r.recipientId = :recipient')
            ->setParameter('recipient', $recipient->toString())
            ->orderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map($this->mapper->receivedToDomain(...), $entities);
    }

    /**
     * @throws MessageNotFoundException si le message de la copie n'existe pas
     */
    public function add(ReceivedMessage $received): void
    {
        $message = $this->em->find(MessageEntity::class, $received->getMessageId()->toString());

        if (!$message instanceof MessageEntity) {
            throw new MessageNotFoundException();
        }

        $this->em->persist($this->mapper->receivedToDoctrine($received, $message));
        $this->em->flush();
    }

    public function save(ReceivedMessage $received): void
    {
        $entity = $this->em->find(ReceivedMessageEntity::class, $received->getId()->toString());

        if (!$entity instanceof ReceivedMessageEntity) {
            throw new MessageNotFoundException();
        }

        $this->mapper->receivedToDoctrine($received, $entity->getMessage(), $entity);
        $this->em->flush();
    }

    public function delete(ReceivedMessage $received): void
    {
        $entity = $this->em->find(ReceivedMessageEntity::class, $received->getId()->toString());

        if (!$entity instanceof ReceivedMessageEntity) {
            return;
        }

        $this->em->remove($entity);
        $this->em->flush();
    }
}
