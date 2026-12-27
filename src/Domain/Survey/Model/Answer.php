<?php

declare(strict_types=1);

namespace App\Domain\Survey\Model;

use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use LogicException;

/**
 * Réponse d'une question de sondage. Elle n'existe que dans sa `Question`, qui seule la crée, la
 * renomme ou la retire ; sa position est son rang dans la liste de la question.
 *
 * Le nombre de votes n'est jamais modifié ici : chaque vote est un incrément atomique du repository,
 * sans charger l'agrégat (`RecordSurveyVoteCommandHandler`). L'agrégat ne le lit que pour savoir si
 * ses réponses sont figées.
 */
final class Answer
{
    private function __construct(
        private readonly AnswerId $id,
        private readonly AnswerTitle $title,
        private readonly int $voteCount,
    ) {
    }

    public static function create(AnswerId $id, AnswerTitle $title): self
    {
        return new self($id, $title, 0);
    }

    public static function reconstitute(AnswerId $id, AnswerTitle $title, int $voteCount): self
    {
        self::assertVoteCountNotNegative($voteCount);

        return new self($id, $title, $voteCount);
    }

    /**
     * La même réponse sous un autre intitulé. Une réponse votée n'est jamais renommée :
     * `Question` le refuse avant d'en arriver là.
     */
    public function retitled(AnswerTitle $title): self
    {
        return new self($this->id, $title, $this->voteCount);
    }

    public function getId(): AnswerId
    {
        return $this->id;
    }

    public function getTitle(): AnswerTitle
    {
        return $this->title;
    }

    public function getVoteCount(): int
    {
        return $this->voteCount;
    }

    private static function assertVoteCountNotNegative(int $voteCount): void
    {
        if ($voteCount < 0) {
            throw new LogicException('A vote count cannot be negative.');
        }
    }
}
