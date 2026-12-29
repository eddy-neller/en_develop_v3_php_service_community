<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Partner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Exception\PartnerTitleAlreadyUsedException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use App\Infrastructure\Persistence\Doctrine\SearchFilter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;

final readonly class DoctrinePartnerRepository implements PartnerRepositoryInterface
{
    /**
     * Champ exposé par l'API → propriété de l'entité. Le titre se trie par son slug : la base range
     * « Éclair » et « zebra » après « Zoo ».
     */
    private const array SORTABLE_FIELDS = [
        'title' => 'p.slug',
        'nbClic' => 'p.clickCount',
        'published' => 'p.published',
        'createdAt' => 'p.createdAt',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private PartnerMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): PartnerId
    {
        return PartnerId::fromString($this->uuidGenerator->generate());
    }

    public function list(
        ?PartnerOwnerId $viewer,
        bool $canSeeUnpublished,
        ?bool $published,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('p')
            ->from(PartnerEntity::class, 'p');

        if (!$canSeeUnpublished && $viewer instanceof PartnerOwnerId) {
            $qb->andWhere('p.published = true OR p.ownerId = :viewer')->setParameter('viewer', $viewer->toString());
        } elseif (!$canSeeUnpublished) {
            $qb->andWhere('p.published = true');
        }

        if (null !== $published) {
            $qb->andWhere('p.published = :published')->setParameter('published', $published);
        }

        if (null !== $search) {
            $conditions = [SearchFilter::text('p.title'), SearchFilter::translatedText('p.description'), SearchFilter::text('p.url')];

            // Le propriétaire n'est montré qu'à l'administrateur : chercher son pseudo le trahirait.
            if ($canSeeUnpublished) {
                $conditions[] = SearchFilter::username('p.ownerId');
            }

            SearchFilter::apply($qb, $search, ...$conditions);
        }

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo (deux partenaires aussi cliqués) : sans clé totale, un partenaire pourrait
        // apparaître sur deux pages et un autre sur aucune.
        $qb->addOrderBy('p.id', 'ASC');

        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof PartnerEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Partner $partner): void
    {
        $this->em->persist($this->mapper->toDoctrine($partner));
        $this->flush();
    }

    public function save(Partner $partner): void
    {
        $entity = $this->em->find(PartnerEntity::class, $partner->getId()->toString());

        if (null === $entity) {
            throw new PartnerNotFoundException();
        }

        $this->mapper->toDoctrine($partner, $entity);
        $this->flush();
    }

    public function delete(Partner $partner): void
    {
        $entity = $this->em->find(PartnerEntity::class, $partner->getId()->toString());

        if (null !== $entity) {
            $this->em->remove($entity);
            $this->em->flush();
        }
    }

    public function findById(PartnerId $id): ?Partner
    {
        $entity = $this->em->find(PartnerEntity::class, $id->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function findByIdForUpdate(PartnerId $id): ?Partner
    {
        $entity = $this->em->find(PartnerEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function findByOwner(PartnerOwnerId $ownerId): array
    {
        return array_map(
            $this->mapper->toDomain(...),
            $this->em->getRepository(PartnerEntity::class)->findBy(['ownerId' => $ownerId->toString()], ['id' => 'ASC']),
        );
    }

    public function isTitleOrSlugTaken(PartnerTitle $title, Slug $slug, ?PartnerId $except = null): bool
    {
        $qb = $this->em->createQueryBuilder()
            ->select('1')
            ->from(PartnerEntity::class, 'p')
            ->where('p.title = :title OR p.slug = :slug')
            ->setParameter('title', $title->toString())
            ->setParameter('slug', $slug->toString())
            ->setMaxResults(1);

        if ($except instanceof PartnerId) {
            $qb->andWhere('p.id != :except')->setParameter('except', $except->toString());
        }

        return [] !== $qb->getQuery()->getScalarResult();
    }

    /**
     * Un `UPDATE … SET click_count = click_count + 1` : PostgreSQL verrouille la ligne le temps de
     * l'écriture, et deux clics simultanés en comptent bien deux, là où un `save()` de l'agrégat lu
     * effacerait les clics comptés entre-temps.
     */
    public function incrementClickCount(PartnerId $id): bool
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE partner SET click_count = click_count + 1 WHERE id = :id AND published = true',
            ['id' => $id->toString()],
        );

        return $updated > 0;
    }

    /**
     * La contrainte unique ne se déclenche que si deux écritures ont passé le contrôle du cas
     * d'usage en même temps : elle répond alors le même 409 que lui, plutôt qu'un 500.
     */
    private function flush(): void
    {
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new PartnerTitleAlreadyUsedException(previous: $exception);
        }
    }
}
