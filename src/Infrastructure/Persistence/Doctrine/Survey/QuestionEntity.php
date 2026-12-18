<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Survey;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Question de sondage. Ses réponses sont une collection qu'elle possède : créées avec elle
 * (`cascade: persist`), supprimées quand elle les retire (`orphanRemoval`) ou disparaît (clé
 * étrangère `ON DELETE CASCADE`).
 *
 * Aucun compteur ici : le nombre de réponses et le total des votes se calculent depuis
 * `survey_answer`, ils ne peuvent pas dériver comme le faisaient ceux de l'API en_develop_v2.
 *
 * Intitulé et slug sont uniques en base aussi : le contrôle du cas d'usage donne le 409, la
 * contrainte arrête deux créations simultanées qu'aucune lecture ne peut départager.
 */
#[ORM\Table(name: 'survey_question')]
#[ORM\UniqueConstraint(name: 'SurveyQuestionTitleUniq', columns: ['title'])]
#[ORM\UniqueConstraint(name: 'SurveyQuestionSlugUniq', columns: ['slug'])]
#[ORM\Index(name: 'SurveyQuestionPublishedIdx', columns: ['published'])]
#[ORM\Entity]
class QuestionEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private UuidInterface $id;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $title;

    #[ORM\Column(type: Types::STRING, length: 128)]
    private string $slug;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $published = false;

    /** @var Collection<int, AnswerEntity> */
    #[ORM\OneToMany(targetEntity: AnswerEntity::class, mappedBy: 'question', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $answers;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->answers = new ArrayCollection();
    }

    public function getId(): UuidInterface
    {
        return $this->id;
    }

    public function setId(UuidInterface $id): void
    {
        $this->id = $id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): void
    {
        $this->published = $published;
    }

    /**
     * @return list<AnswerEntity> dans l'ordre d'affichage
     */
    public function getAnswers(): array
    {
        $answers = $this->answers->getValues();
        usort($answers, static fn (AnswerEntity $left, AnswerEntity $right): int => $left->getPosition() <=> $right->getPosition());

        return $answers;
    }

    public function addAnswer(AnswerEntity $answer): void
    {
        $this->answers->add($answer);
    }

    public function removeAnswer(AnswerEntity $answer): void
    {
        $this->answers->removeElement($answer);
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeImmutable $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }
}
