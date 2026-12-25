<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Guestbook;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;

final readonly class DoctrineSignatureRepository implements SignatureRepositoryInterface
{
    /** Champ exposé par l'API → propriété de l'entité. */
    private const array SORTABLE_FIELDS = ['createdAt' => 's.createdAt'];

    public function __construct(
        private EntityManagerInterface $em,
        private SignatureMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): SignatureId
    {
        return SignatureId::fromString($this->uuidGenerator->generate());
    }

    public function list(?string $search, array $orderBy, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('s')
            ->from(SignatureEntity::class, 's');

        if (null !== $search) {
            $qb->andWhere('SEARCHABLE(s.author) LIKE SEARCHABLE(:search) OR SEARCHABLE(s.message) LIKE SEARCHABLE(:search)')
                ->setParameter('search', '%' . addcslashes($search, '%_\\') . '%');
        }

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo (`created_at` est à la seconde) : sans clé totale, une signature
        // pourrait apparaître sur deux pages et une autre sur aucune.
        $qb->addOrderBy('s.id', 'ASC');

        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof SignatureEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Signature $signature): void
    {
        $this->em->persist($this->mapper->toDoctrine($signature));
        $this->em->flush();
    }

    public function save(Signature $signature): void
    {
        $entity = $this->em->find(SignatureEntity::class, $signature->getId()->toString());

        if (null === $entity) {
            throw new SignatureNotFoundException();
        }

        $this->mapper->toDoctrine($signature, $entity);
        $this->em->flush();
    }

    public function delete(Signature $signature): void
    {
        $entity = $this->em->find(SignatureEntity::class, $signature->getId()->toString());

        if (null !== $entity) {
            $this->em->remove($entity);
            $this->em->flush();
        }
    }

    public function findById(SignatureId $id): ?Signature
    {
        $entity = $this->em->find(SignatureEntity::class, $id->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }
}
