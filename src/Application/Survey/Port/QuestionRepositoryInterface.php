<?php

declare(strict_types=1);

namespace App\Application\Survey\Port;

use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Exception\SurveyAnswersFrozenException;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;

interface QuestionRepositoryInterface
{
    public function nextIdentity(): QuestionId;

    public function nextAnswerIdentity(): AnswerId;

    /**
     * Les questions que ce lecteur peut voir : les publiées, ou toutes. Même règle que
     * `Question::isVisibleTo()`, traduite en requête pour que la pagination porte dessus.
     *
     * @param bool                        $canSeeUnpublished vrai pour un administrateur : il voit tout
     * @param bool|null                   $published         filtre appliqué à ce que le lecteur voit ; `null` : publiées ou non
     * @param string|null                 $search            texte à trouver dans la question ou l'une de ses réponses, sans casse ni accents obligatoires
     * @param array<string, 'ASC'|'DESC'> $orderBy           champs de `DisplayListQuestionQuery::SORT_FIELDS`
     *
     * @return array{items: list<Question>, totalItems: int, totalPages: int}
     */
    public function list(
        bool $canSeeUnpublished,
        ?bool $published,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array;

    public function add(Question $question): void;

    /**
     * @throws SurveyAnswersFrozenException si les réponses changent alors qu'un vote est arrivé
     *                                      depuis la lecture de la question
     */
    public function save(Question $question): void;

    public function delete(Question $question): void;

    public function findById(QuestionId $id): ?Question;

    /**
     * Une autre question (que `$except`) porte-t-elle déjà cet intitulé ou ce slug ?
     */
    public function isTitleOrSlugTaken(QuestionTitle $title, Slug $slug, ?QuestionId $except = null): bool;

    /**
     * Ajoute un vote à une réponse d'une question **publiée**, en une seule requête atomique.
     *
     * @return bool `false` si aucune réponse d'une question publiée ne porte cet identifiant
     */
    public function incrementVoteCount(AnswerId $id): bool;
}
