<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mailbox;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;

final readonly class DoctrineMessageRepository implements MessageRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private MailboxMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): MessageId
    {
        return MessageId::fromString($this->uuidGenerator->generate());
    }

    public function findById(MessageId $id): ?Message
    {
        $entity = $this->em->find(MessageEntity::class, $id->toString());

        return $entity instanceof MessageEntity ? $this->mapper->messageToDomain($entity) : null;
    }

    public function findByIds(array $ids): array
    {
        $values = array_values(array_unique(array_map(static fn (MessageId $id): string => $id->toString(), $ids)));

        if ([] === $values) {
            return [];
        }

        /** @var list<MessageEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('m')
            ->from(MessageEntity::class, 'm')
            ->where('m.id IN (:ids)')
            ->setParameter('ids', $values)
            ->getQuery()
            ->getResult();

        $found = [];

        foreach ($entities as $entity) {
            $found[$entity->getId()->toString()] = $this->mapper->messageToDomain($entity);
        }

        return $found;
    }

    public function listSentBy(MemberId $sender, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('m')
            ->from(MessageEntity::class, 'm')
            ->where('m.senderId = :sender')
            ->setParameter('sender', $sender->toString())
            ->orderBy('m.createdAt', 'DESC')
            // Départage des messages envoyés dans la même seconde : sans clé totale, l'un pourrait
            // apparaître sur deux pages.
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult(max(0, ($page - 1) * $itemsPerPage))
            ->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];

        foreach ($paginator as $entity) {
            if ($entity instanceof MessageEntity) {
                $items[] = $this->mapper->messageToDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Message $message): void
    {
        $this->em->persist($this->mapper->messageToDoctrine($message));
        $this->em->flush();
    }

    /**
     * En SQL, en deux requêtes : les messages sans copie partent, puis les autres perdent leur auteur.
     * Les entités déjà chargées sont détachées, pour qu'aucune ne réécrive l'ancien auteur.
     */
    public function forgetSender(MemberId $sender): void
    {
        $connection = $this->em->getConnection();

        $connection->executeStatement(
            'DELETE FROM mailbox_message m WHERE m.sender_id = :sender AND NOT EXISTS (SELECT 1 FROM mailbox_received_message r WHERE r.message_id = m.id)',
            ['sender' => $sender->toString()],
        );
        $connection->executeStatement('UPDATE mailbox_message SET sender_id = NULL WHERE sender_id = :sender', ['sender' => $sender->toString()]);

        $this->em->clear();
    }

    public function deleteIfOrphan(MessageId $id): void
    {
        $this->em->getConnection()->executeStatement(
            'DELETE FROM mailbox_message m WHERE m.id = :id AND m.sender_id IS NULL AND NOT EXISTS (SELECT 1 FROM mailbox_received_message r WHERE r.message_id = m.id)',
            ['id' => $id->toString()],
        );
    }
}
