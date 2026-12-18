<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Survey;

use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Model\Answer;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use Ramsey\Uuid\Uuid;

final class QuestionMapper
{
    public function toDomain(QuestionEntity $entity): Question
    {
        return Question::reconstitute(
            id: QuestionId::fromString($entity->getId()->toString()),
            title: QuestionTitle::fromString($entity->getTitle()),
            slug: Slug::fromString($entity->getSlug()),
            published: $entity->isPublished(),
            answers: array_map(
                static fn (AnswerEntity $answer): Answer => Answer::reconstitute(
                    AnswerId::fromString($answer->getId()->toString()),
                    AnswerTitle::fromString($answer->getTitle()),
                    $answer->getVoteCount(),
                ),
                $entity->getAnswers(),
            ),
            createdAt: $entity->getCreatedAt(),
            updatedAt: $entity->getUpdatedAt(),
        );
    }

    /**
     * Identifiants et `createdAt` ne sont écrits que sur la branche de création : réaffectés à
     * chaque `save()`, ils rendraient l'entité sale sans que rien n'ait changé
     * (`src/Infrastructure/AGENTS.md`, « Champs immuables »).
     *
     * Les réponses se synchronisent par identifiant : une réponse gardée est mise à jour sur place,
     * une nouvelle est ajoutée, une absente est retirée (et supprimée, `orphanRemoval`). Le nombre de
     * votes n'est écrit que pour une réponse neuve : voir `AnswerEntity`.
     */
    public function toDoctrine(Question $question, ?QuestionEntity $entity = null): QuestionEntity
    {
        if (!$entity instanceof QuestionEntity) {
            $entity = new QuestionEntity();
            $entity->setId(Uuid::fromString($question->getId()->toString()));
            $entity->setCreatedAt($question->getCreatedAt());
        }

        $entity->setTitle($question->getTitle()->toString());
        $entity->setSlug($question->getSlug()->toString());
        $entity->setPublished($question->isPublished());
        $entity->setUpdatedAt($question->getUpdatedAt());

        $current = [];
        foreach ($entity->getAnswers() as $answerEntity) {
            $current[$answerEntity->getId()->toString()] = $answerEntity;
        }

        foreach ($question->getAnswers() as $position => $answer) {
            $id = $answer->getId()->toString();
            $answerEntity = $current[$id] ?? null;
            unset($current[$id]);

            if (!$answerEntity instanceof AnswerEntity) {
                $answerEntity = new AnswerEntity();
                $answerEntity->setId(Uuid::fromString($id));
                $answerEntity->setQuestion($entity);
                $answerEntity->setVoteCount($answer->getVoteCount());
                $entity->addAnswer($answerEntity);
            }

            $answerEntity->setTitle($answer->getTitle()->toString());
            $answerEntity->setPosition($position);
        }

        foreach ($current as $removed) {
            $entity->removeAnswer($removed);
        }

        return $entity;
    }

    /**
     * Les réponses de l'agrégat diffèrent-elles de celles de l'entité (identifiants, intitulés ou
     * ordre) ? Le nombre de votes n'entre pas dans la comparaison : il n'est jamais recopié.
     */
    public function answersDiffer(Question $question, QuestionEntity $entity): bool
    {
        $stored = array_map(
            static fn (AnswerEntity $answer): array => [$answer->getId()->toString(), $answer->getTitle()],
            $entity->getAnswers(),
        );
        $wanted = array_map(
            static fn (Answer $answer): array => [$answer->getId()->toString(), $answer->getTitle()->toString()],
            $question->getAnswers(),
        );

        return $stored !== $wanted;
    }
}
