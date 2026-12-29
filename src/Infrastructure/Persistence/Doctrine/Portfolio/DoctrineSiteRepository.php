<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Portfolio;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Exception\SiteTitleAlreadyUsedException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use App\Infrastructure\Persistence\Doctrine\SearchFilter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;

final readonly class DoctrineSiteRepository implements SiteRepositoryInterface
{
    /**
     * Champ exposé par l'API → propriété de l'entité. Le titre se trie par son slug : la base range
     * « Éclair » et « zebra » après « Zoo ».
     */
    private const array SORTABLE_FIELDS = [
        'title' => 's.slug',
        'date' => 's.date',
        'nbClic' => 's.clickCount',
        'published' => 's.published',
        'createdAt' => 's.createdAt',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private SiteMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): SiteId
    {
        return SiteId::fromString($this->uuidGenerator->generate());
    }

    public function list(?bool $published, ?string $search, array $orderBy, int $page, int $itemsPerPage): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('s')
            ->from(SiteEntity::class, 's');

        if (null !== $published) {
            $qb->andWhere('s.published = :published')->setParameter('published', $published);
        }

        if (null !== $search) {
            SearchFilter::apply(
                $qb,
                $search,
                SearchFilter::text('s.title'),
                SearchFilter::translatedText('s.description'),
                SearchFilter::translatedText('s.role'),
                SearchFilter::text('s.technology'),
                SearchFilter::text('s.url'),
            );
        }

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo (deux sites du même jour) : sans clé totale, un site pourrait
        // apparaître sur deux pages et un autre sur aucune.
        $qb->addOrderBy('s.id', 'ASC');

        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof SiteEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Site $site): void
    {
        $this->em->persist($this->mapper->toDoctrine($site));
        $this->flush();
    }

    public function save(Site $site): void
    {
        $entity = $this->em->find(SiteEntity::class, $site->getId()->toString());

        if (null === $entity) {
            throw new SiteNotFoundException();
        }

        $this->mapper->toDoctrine($site, $entity);
        $this->flush();
    }

    public function delete(Site $site): void
    {
        $entity = $this->em->find(SiteEntity::class, $site->getId()->toString());

        if (null !== $entity) {
            $this->em->remove($entity);
            $this->em->flush();
        }
    }

    public function findById(SiteId $id): ?Site
    {
        $entity = $this->em->find(SiteEntity::class, $id->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function findByIdForUpdate(SiteId $id): ?Site
    {
        $entity = $this->em->find(SiteEntity::class, $id->toString(), LockMode::PESSIMISTIC_WRITE);

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function isTitleOrSlugTaken(SiteTitle $title, Slug $slug, ?SiteId $except = null): bool
    {
        $qb = $this->em->createQueryBuilder()
            ->select('1')
            ->from(SiteEntity::class, 's')
            ->where('s.title = :title OR s.slug = :slug')
            ->setParameter('title', $title->toString())
            ->setParameter('slug', $slug->toString())
            ->setMaxResults(1);

        if ($except instanceof SiteId) {
            $qb->andWhere('s.id != :except')->setParameter('except', $except->toString());
        }

        return [] !== $qb->getQuery()->getScalarResult();
    }

    /**
     * Un `UPDATE … SET click_count = click_count + 1` : PostgreSQL verrouille la ligne le temps de
     * l'écriture, et deux clics simultanés en comptent bien deux, là où un `save()` de l'agrégat lu
     * effacerait les clics comptés entre-temps.
     */
    public function incrementClickCount(SiteId $id): bool
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE portfolio_site SET click_count = click_count + 1 WHERE id = :id AND published = true',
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
            throw new SiteTitleAlreadyUsedException(previous: $exception);
        }
    }
}
