<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Survey;

use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Exception\QuestionNotFoundException;
use App\Domain\Survey\Exception\QuestionTitleAlreadyUsedException;
use App\Domain\Survey\Exception\SurveyAnswersFrozenException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use App\Infrastructure\Adapter\Uuid\UuidGeneratorInterface;
use App\Infrastructure\Persistence\Doctrine\SearchFilter;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final readonly class DoctrineQuestionRepository implements QuestionRepositoryInterface
{
    /**
     * Champ exposé par l'API → expression de tri. Les deux compteurs ne sont pas stockés : ils se
     * calculent par sous-requête, triés sous les alias `HIDDEN` de `list()`. Le titre se trie par son
     * slug : la base range « Éclair » et « zebra » après « Zoo ».
     */
    private const array SORTABLE_FIELDS = [
        'title' => 'q.slug',
        'nbAnswer' => 'answerCount',
        'nbVote' => 'voteCount',
        'published' => 'q.published',
        'createdAt' => 'q.createdAt',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private QuestionMapper $mapper,
        private UuidGeneratorInterface $uuidGenerator,
    ) {
    }

    public function nextIdentity(): QuestionId
    {
        return QuestionId::fromString($this->uuidGenerator->generate());
    }

    public function nextAnswerIdentity(): AnswerId
    {
        return AnswerId::fromString($this->uuidGenerator->generate());
    }

    /**
     * Deux temps : la page d'identifiants, triée et limitée sans joindre les réponses (une jointure
     * vers une collection ferait porter le `LIMIT` sur des lignes de réponses), puis les questions de
     * la page avec leurs réponses, en une requête.
     */
    public function list(
        bool $canSeeUnpublished,
        ?bool $published,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array {
        $count = $this->visibleQuestions($canSeeUnpublished, $published, $search)->select('COUNT(q.id)');
        $totalItems = (int) $count->getQuery()->getSingleScalarResult();

        $ids = $this->visibleQuestions($canSeeUnpublished, $published, $search)
            ->select('q.id')
            ->addSelect(sprintf('(SELECT COUNT(a1.id) FROM %s a1 WHERE a1.question = q) AS HIDDEN answerCount', AnswerEntity::class))
            ->addSelect(sprintf('(SELECT SUM(a2.voteCount) FROM %s a2 WHERE a2.question = q) AS HIDDEN voteCount', AnswerEntity::class));

        foreach ($orderBy as $field => $direction) {
            if (isset(self::SORTABLE_FIELDS[$field])) {
                $ids->addOrderBy(self::SORTABLE_FIELDS[$field], 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC');
            }
        }

        // Départage des ex aequo (deux questions aussi votées) : sans clé totale, une question
        // pourrait apparaître sur deux pages et une autre sur aucune.
        $ids->addOrderBy('q.id', 'ASC');
        $ids->setFirstResult(max(0, ($page - 1) * $itemsPerPage))->setMaxResults($itemsPerPage);

        /** @var list<string> $pageIds */
        $pageIds = array_map(static fn (array $row): string => (string) $row['id'], $ids->getQuery()->getArrayResult());

        return [
            'items' => $this->findAllById($pageIds),
            'totalItems' => $totalItems,
            'totalPages' => $itemsPerPage > 0 ? (int) ceil($totalItems / $itemsPerPage) : 1,
        ];
    }

    public function add(Question $question): void
    {
        $this->em->persist($this->mapper->toDoctrine($question));
        $this->flush();
    }

    /**
     * Le gel des réponses est vérifié par l'agrégat sur les votes qu'il a lus. Un vote arrivé
     * depuis lui échappe : avant de toucher aux réponses, leurs lignes sont donc relues et
     * verrouillées (`FOR UPDATE`) jusqu'au commit. Un vote en cours fait attendre cette lecture,
     * puis la fait échouer ; un vote suivant attend le commit, et ne trouve plus la réponse retirée.
     */
    public function save(Question $question): void
    {
        $entity = $this->findEntity($question->getId());

        if (!$entity instanceof QuestionEntity) {
            throw new QuestionNotFoundException();
        }

        if ($this->mapper->answersDiffer($question, $entity) && $this->lockVoteCount($question->getId()) > 0) {
            throw new SurveyAnswersFrozenException();
        }

        $this->mapper->toDoctrine($question, $entity);
        $this->flush();
    }

    public function delete(Question $question): void
    {
        $entity = $this->em->find(QuestionEntity::class, $question->getId()->toString());

        if (null !== $entity) {
            $this->em->remove($entity);
            $this->em->flush();
        }
    }

    public function findById(QuestionId $id): ?Question
    {
        $entity = $this->findEntity($id);

        return $entity instanceof QuestionEntity ? $this->mapper->toDomain($entity) : null;
    }

    public function isTitleOrSlugTaken(QuestionTitle $title, Slug $slug, ?QuestionId $except = null): bool
    {
        $qb = $this->em->createQueryBuilder()
            ->select('1')
            ->from(QuestionEntity::class, 'q')
            ->where('q.title = :title OR q.slug = :slug')
            ->setParameter('title', $title->toString())
            ->setParameter('slug', $slug->toString())
            ->setMaxResults(1);

        if ($except instanceof QuestionId) {
            $qb->andWhere('q.id != :except')->setParameter('except', $except->toString());
        }

        return [] !== $qb->getQuery()->getScalarResult();
    }

    /**
     * Un `UPDATE … SET vote_count = vote_count + 1` : PostgreSQL verrouille la ligne le temps de
     * l'écriture, deux votes simultanés en comptent bien deux, et aucun agrégat n'est chargé. La
     * jointure sur la question limite le vote aux questions publiées.
     */
    public function incrementVoteCount(AnswerId $id): bool
    {
        $updated = $this->em->getConnection()->executeStatement(
            'UPDATE survey_answer a SET vote_count = a.vote_count + 1 FROM survey_question q WHERE a.id = :id AND q.id = a.question_id AND q.published = true',
            ['id' => $id->toString()],
        );

        return $updated > 0;
    }

    private function visibleQuestions(bool $canSeeUnpublished, ?bool $published, ?string $search): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()->from(QuestionEntity::class, 'q');

        if (!$canSeeUnpublished) {
            $qb->andWhere('q.published = true');
        }

        if (null !== $published) {
            $qb->andWhere('q.published = :published')->setParameter('published', $published);
        }

        if (null !== $search) {
            SearchFilter::apply($qb, $search, SearchFilter::text('q.title'), sprintf(
                'EXISTS (SELECT a0.id FROM %s a0 WHERE a0.question = q AND %s)',
                AnswerEntity::class,
                SearchFilter::text('a0.title'),
            ));
        }

        return $qb;
    }

    private function findEntity(QuestionId $id): ?QuestionEntity
    {
        $entity = $this->em->createQueryBuilder()
            ->select('q', 'a')
            ->from(QuestionEntity::class, 'q')
            ->leftJoin('q.answers', 'a')
            ->where('q.id = :id')
            ->setParameter('id', $id->toString())
            ->getQuery()
            ->getOneOrNullResult();

        return $entity instanceof QuestionEntity ? $entity : null;
    }

    /**
     * @param list<string> $ids
     *
     * @return list<Question> dans l'ordre de `$ids`
     */
    private function findAllById(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<QuestionEntity> $entities */
        $entities = $this->em->createQueryBuilder()
            ->select('q', 'a')
            ->from(QuestionEntity::class, 'q')
            ->leftJoin('q.answers', 'a')
            ->where('q.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($entities as $entity) {
            $byId[$entity->getId()->toString()] = $entity;
        }

        $questions = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $questions[] = $this->mapper->toDomain($byId[$id]);
            }
        }

        return $questions;
    }

    /**
     * Relit les votes des réponses de la question en verrouillant leurs lignes jusqu'au commit.
     */
    private function lockVoteCount(QuestionId $id): int
    {
        /** @var list<int|string> $counts */
        $counts = $this->em->getConnection()->fetchFirstColumn(
            'SELECT vote_count FROM survey_answer WHERE question_id = :id FOR UPDATE',
            ['id' => $id->toString()],
        );

        return array_sum(array_map(intval(...), $counts));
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
            throw new QuestionTitleAlreadyUsedException(previous: $exception);
        }
    }
}
