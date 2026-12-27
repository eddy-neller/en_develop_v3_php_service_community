<?php

declare(strict_types=1);

namespace App\Domain\Survey\Model;

use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Event\QuestionCreatedEvent;
use App\Domain\Survey\Event\QuestionDeletedEvent;
use App\Domain\Survey\Event\QuestionPublishedEvent;
use App\Domain\Survey\Event\QuestionRevisedEvent;
use App\Domain\Survey\Event\QuestionUnpublishedEvent;
use App\Domain\Survey\Exception\InvalidAnswerListException;
use App\Domain\Survey\Exception\SurveyAnswersFrozenException;
use App\Domain\Survey\ValueObject\AnswerDraft;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use DateTimeImmutable;
use LogicException;

/**
 * Question de sondage et ses réponses, dans l'ordre où elles s'affichent.
 *
 * Seul l'administrateur la crée, la corrige, la publie et la supprime ; aucun compte n'en est
 * l'auteur. Elle naît non publiée, avec 2 à 8 réponses aux intitulés distincts. Les visiteurs ne la
 * voient, et ne votent, qu'une fois publiée.
 *
 * **Dès le premier vote, les réponses sont figées** (`SurveyAnswersFrozenException`) : un vote porte
 * sur une réponse précise, la changer en changerait le sens. L'intitulé et la publication restent
 * modifiables.
 */
final class Question
{
    use DomainEventTrait;

    public const int MIN_ANSWERS = 2;

    public const int MAX_ANSWERS = 8;

    /**
     * @param list<Answer> $answers
     */
    private function __construct(
        private readonly QuestionId $id,
        private QuestionTitle $title,
        private Slug $slug,
        private bool $published,
        private array $answers,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param list<AnswerDraft> $answers toutes nouvelles (`AnswerDraft::fresh()`), dans l'ordre d'affichage
     */
    public static function create(
        QuestionId $id,
        QuestionTitle $title,
        Slug $slug,
        array $answers,
        DateTimeImmutable $now,
    ): self {
        $question = new self(
            id: $id,
            title: $title,
            slug: $slug,
            published: false,
            answers: [],
            createdAt: $now,
            updatedAt: $now,
        );

        $question->answers = $question->answersFrom($answers);
        $question->recordEvent(new QuestionCreatedEvent($id, $now));

        return $question;
    }

    /**
     * @param list<Answer> $answers dans l'ordre d'affichage
     */
    public static function reconstitute(
        QuestionId $id,
        QuestionTitle $title,
        Slug $slug,
        bool $published,
        array $answers,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self(
            id: $id,
            title: $title,
            slug: $slug,
            published: $published,
            answers: $answers,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Correction de la question. Un champ omis (`null`) reste inchangé ; une correction qui ne
     * change rien n'enregistre aucun fait. Le slug suit l'intitulé : l'un ne se donne jamais sans
     * l'autre.
     *
     * `$answers` remplace la liste entière : une réponse existante absente est retirée, une réponse
     * nouvelle est ajoutée, l'ordre est celui de la liste. La même liste, dans le même ordre et sous
     * les mêmes intitulés, n'est pas un changement : elle passe même une fois les réponses figées.
     *
     * @param list<AnswerDraft>|null $answers
     */
    public function revise(?QuestionTitle $title, ?Slug $slug, ?array $answers, DateTimeImmutable $now): void
    {
        $this->assertTitleAndSlugTogether($title, $slug);

        // Tout est validé avant la première modification : une correction refusée ne laisse rien
        // de modifié derrière elle.
        $newAnswers = null;
        if (null !== $answers) {
            $candidate = $this->answersFrom($answers);

            if (!$this->hasSameAnswersAs($candidate)) {
                $this->assertAnswersNotFrozen();
                $newAnswers = $candidate;
            }
        }

        $changed = false;

        if ($title instanceof QuestionTitle && $slug instanceof Slug && (!$title->equals($this->title) || !$slug->equals($this->slug))) {
            $this->title = $title;
            $this->slug = $slug;
            $changed = true;
        }

        if (null !== $newAnswers) {
            $this->answers = $newAnswers;
            $changed = true;
        }

        if (!$changed) {
            return;
        }

        $this->touch($now);
        $this->recordEvent(new QuestionRevisedEvent($this->id, $now));
    }

    public function publish(DateTimeImmutable $now): void
    {
        if ($this->published) {
            return;
        }

        $this->published = true;
        $this->touch($now);
        $this->recordEvent(new QuestionPublishedEvent($this->id, $now));
    }

    public function unpublish(DateTimeImmutable $now): void
    {
        if (!$this->published) {
            return;
        }

        $this->published = false;
        $this->touch($now);
        $this->recordEvent(new QuestionUnpublishedEvent($this->id, $now));
    }

    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new QuestionDeletedEvent($this->id, $now));
    }

    /**
     * Une question non publiée n'existe que pour l'administrateur, qui voit tout.
     */
    public function isVisibleTo(bool $canSeeUnpublished): bool
    {
        return $this->published || $canSeeUnpublished;
    }

    public function hasVotes(): bool
    {
        return $this->getVoteCount() > 0;
    }

    /**
     * Le total des votes de ses réponses : calculé, jamais stocké, il ne peut pas dériver d'elles
     * comme le faisait le compteur de l'API en_develop_v2 (et sa commande `app:survey:nb-vote`).
     * Il épargne aussi le vote : un vote n'incrémente que sa réponse, alors qu'un total stocké
     * ferait passer tous les votes d'une même question par la même ligne, les uns derrière les
     * autres. Le calcul, lui, ne coûte presque rien : 8 réponses au plus par question.
     */
    public function getVoteCount(): int
    {
        return array_sum(array_map(static fn (Answer $answer): int => $answer->getVoteCount(), $this->answers));
    }

    public function getId(): QuestionId
    {
        return $this->id;
    }

    public function getTitle(): QuestionTitle
    {
        return $this->title;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    /**
     * @return list<Answer> dans l'ordre d'affichage
     */
    public function getAnswers(): array
    {
        return $this->answers;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Construit la liste demandée en vérifiant ses règles : 2 à 8 réponses, intitulés distincts
     * (sans tenir compte de la casse : « Oui » et « oui » sont la même réponse), et des réponses
     * existantes qui sont bien les siennes, chacune une seule fois.
     *
     * @param list<AnswerDraft> $drafts
     *
     * @return list<Answer>
     */
    private function answersFrom(array $drafts): array
    {
        $this->assertAnswerCountAllowed(count($drafts));

        $titles = [];
        $usedIds = [];
        $answers = [];

        foreach ($drafts as $draft) {
            $key = mb_strtolower($draft->getTitle()->toString());
            $this->assertTitleNotAlreadyListed($key, $titles);
            $titles[$key] = true;

            $answers[] = $draft->isExisting()
                ? $this->existingAnswer($draft, $usedIds)
                : Answer::create($draft->getId(), $draft->getTitle());
        }

        return $answers;
    }

    /**
     * @param array<string, true> $usedIds les réponses existantes déjà reprises dans la liste
     */
    private function existingAnswer(AnswerDraft $draft, array &$usedIds): Answer
    {
        $id = $draft->getId()->toString();

        $this->assertNotAlreadyListed($id, $usedIds);

        $answer = $this->findAnswer($draft->getId()) ?? throw InvalidAnswerListException::unknownAnswer($id);
        $usedIds[$id] = true;

        return $answer->getTitle()->equals($draft->getTitle()) ? $answer : $answer->retitled($draft->getTitle());
    }

    private function findAnswer(AnswerId $id): ?Answer
    {
        return array_find($this->answers, static fn (Answer $answer): bool => $answer->getId()->equals($id));
    }

    /**
     * @param list<Answer> $answers
     */
    private function hasSameAnswersAs(array $answers): bool
    {
        if (count($answers) !== count($this->answers)) {
            return false;
        }

        foreach ($answers as $position => $answer) {
            $current = $this->answers[$position];

            if (!$answer->getId()->equals($current->getId()) || !$answer->getTitle()->equals($current->getTitle())) {
                return false;
            }
        }

        return true;
    }

    private function assertTitleAndSlugTogether(?QuestionTitle $title, ?Slug $slug): void
    {
        if ((!$title instanceof QuestionTitle) !== (!$slug instanceof Slug)) {
            throw new LogicException('A question title and its slug are revised together.');
        }
    }

    private function assertAnswersNotFrozen(): void
    {
        if ($this->hasVotes()) {
            throw new SurveyAnswersFrozenException();
        }
    }

    private function assertAnswerCountAllowed(int $count): void
    {
        if ($count < self::MIN_ANSWERS) {
            throw InvalidAnswerListException::tooFew(self::MIN_ANSWERS);
        }

        if ($count > self::MAX_ANSWERS) {
            throw InvalidAnswerListException::tooMany(self::MAX_ANSWERS);
        }
    }

    /** @param array<string, true> $titles */
    private function assertTitleNotAlreadyListed(string $title, array $titles): void
    {
        if (isset($titles[$title])) {
            throw InvalidAnswerListException::duplicateTitle();
        }
    }

    /** @param array<string, true> $usedIds */
    private function assertNotAlreadyListed(string $id, array $usedIds): void
    {
        if (isset($usedIds[$id])) {
            throw InvalidAnswerListException::repeatedAnswer($id);
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
