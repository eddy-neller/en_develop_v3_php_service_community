<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Survey;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Réponse d'une question, à sa place (`position`, à partir de 0) dans la liste.
 *
 * `vote_count` n'est écrit qu'à la création, puis seulement par
 * `DoctrineQuestionRepository::incrementVoteCount()` : un `UPDATE` atomique, jamais une valeur
 * recopiée depuis l'agrégat, qui effacerait les votes comptés entre sa lecture et son
 * enregistrement.
 */
#[ORM\Table(name: 'survey_answer')]
#[ORM\Index(name: 'SurveyAnswerQuestionIdx', columns: ['question_id'])]
#[ORM\Entity]
class AnswerEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\ManyToOne(targetEntity: QuestionEntity::class, inversedBy: 'answers')]
    #[ORM\JoinColumn(name: 'question_id', nullable: false, onDelete: 'CASCADE')]
    private QuestionEntity $question;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $title;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $voteCount = 0;

    public function getId(): UuidInterface
    {
        return $this->id;
    }

    public function setId(UuidInterface $id): void
    {
        $this->id = $id;
    }

    public function getQuestion(): QuestionEntity
    {
        return $this->question;
    }

    public function setQuestion(QuestionEntity $question): void
    {
        $this->question = $question;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getVoteCount(): int
    {
        return $this->voteCount;
    }

    public function setVoteCount(int $voteCount): void
    {
        $this->voteCount = $voteCount;
    }
}
