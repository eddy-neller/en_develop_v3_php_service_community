<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\News;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\News\Exception\ArticleNotFoundException;
use App\Domain\News\Exception\ArticleTitleAlreadyUsedException;
use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\LocalizedText;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

final readonly class DoctrineArticleRepository implements ArticleRepositoryInterface
{
    /**
     * Champ exposé par l'API → propriété de l'entité. Le titre se trie par son slug : tiré du titre
     * anglais, il en suit l'ordre alphabétique, quand le JSONB du titre n'en a aucun.
     */
    private const array SORTABLE_FIELDS = [
        'title' => 'a.slug',
        'nbComment' => 'a.commentCount',
        'published' => 'a.published',
        'createdAt' => 'a.createdAt',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private ArticleMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): ArticleId
    {
        return ArticleId::fromString($this->uuidGenerator->generate());
    }

    public function list(
        ?AuthorId $viewer,
        bool $canSeeUnpublished,
        ?bool $published,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('a')
            ->from(ArticleEntity::class, 'a');

        if (!$canSeeUnpublished && $viewer instanceof AuthorId) {
            $qb->andWhere('a.published = true OR a.authorId = :viewer')->setParameter('viewer', $viewer->toString());
        } elseif (!$canSeeUnpublished) {
            $qb->andWhere('a.published = true');
        }

        if (null !== $published) {
            $qb->andWhere('a.published = :published')->setParameter('published', $published);
        }

        if (null !== $search) {
            $this->search($qb, $search);
        }

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $qb->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo (deux articles écrits dans la même seconde) : sans clé totale, un
        // article pourrait apparaître sur deux pages et un autre sur aucune.
        $qb->addOrderBy('a.id', 'ASC');

        $qb->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        $paginator = new Paginator($qb, false);
        $paginator->setUseOutputWalkers(false);

        $totalItems = count($paginator);

        $items = [];
        foreach ($paginator as $entity) {
            if ($entity instanceof ArticleEntity) {
                $items[] = $this->mapper->toDomain($entity);
            }
        }

        return [
            'items' => $items,
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Article $article): void
    {
        $this->em->persist($this->mapper->toDoctrine($article));
        $this->flush();
    }

    public function save(Article $article): void
    {
        $entity = $this->em->find(ArticleEntity::class, $article->getId()->toString());

        if (null === $entity) {
            throw new ArticleNotFoundException();
        }

        $this->mapper->toDoctrine($article, $entity);
        $this->flush();
    }

    /**
     * Les commentaires partent avec l'article, par la clé étrangère `ON DELETE CASCADE` : aucun n'est
     * chargé pour cela.
     */
    public function delete(Article $article): void
    {
        $entity = $this->em->find(ArticleEntity::class, $article->getId()->toString());

        if (null !== $entity) {
            $this->em->remove($entity);
            $this->em->flush();
        }
    }

    public function findById(ArticleId $id): ?Article
    {
        $entity = $this->em->find(ArticleEntity::class, $id->toString());

        return null === $entity ? null : $this->mapper->toDomain($entity);
    }

    public function findByAuthor(AuthorId $authorId): array
    {
        return array_map(
            $this->mapper->toDomain(...),
            $this->em->getRepository(ArticleEntity::class)->findBy(['authorId' => $authorId->toString()], ['id' => 'ASC']),
        );
    }

    /**
     * Le titre est unique par sa traduction anglaise, lue dans le JSONB : DQL n'a pas l'opérateur
     * `->>`, la requête est donc écrite en SQL.
     */
    public function isTitleOrSlugTaken(ArticleTitle $title, Slug $slug, ?ArticleId $except = null): bool
    {
        $sql = "SELECT 1 FROM news_article WHERE (title->>'en' = :title OR slug = :slug)";
        $parameters = ['title' => $title->toString(), 'slug' => $slug->toString()];

        if ($except instanceof ArticleId) {
            $sql .= ' AND id <> :except';
            $parameters['except'] = $except->toString();
        }

        return false !== $this->em->getConnection()->fetchOne($sql . ' LIMIT 1', $parameters);
    }

    /**
     * Le pseudo de l'auteur se lit dans la table des membres, comme dans
     * `DoctrineNewsAuthorDirectory` : un membre supprimé n'est plus un auteur.
     */
    private function search(QueryBuilder $qb, string $search): void
    {
        $author = $this->em->createQueryBuilder()
            ->select('m.userAccountId')
            ->from(MemberEntity::class, 'm')
            ->where('m.status = :active')
            ->andWhere('SEARCHABLE(m.username) LIKE SEARCHABLE(:search)');

        $matches = [$qb->expr()->in('a.authorId', $author->getDQL())];

        foreach (LocalizedText::SUPPORTED_LOCALES as $locale) {
            foreach (['a.title', 'a.content'] as $field) {
                $matches[] = sprintf("SEARCHABLE(TRANSLATION(%s, '%s')) LIKE SEARCHABLE(:search)", $field, $locale);
            }
        }

        $qb->andWhere($qb->expr()->orX(...$matches))
            ->setParameter('active', MemberStatus::Active->value)
            ->setParameter('search', '%' . addcslashes($search, '%_\\') . '%');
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
            throw new ArticleTitleAlreadyUsedException(previous: $exception);
        }
    }
}
