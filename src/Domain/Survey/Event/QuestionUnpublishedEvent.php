<?php

declare(strict_types=1);

namespace App\Domain\Survey\Event;

use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use App\Domain\Survey\ValueObject\QuestionId;
use DateTimeImmutable;

/**
 * Question retirée de la vue des visiteurs, votes compris.
 */
final readonly class QuestionUnpublishedEvent implements SurveyDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private QuestionId $questionId,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getQuestionId(): QuestionId
    {
        return $this->questionId;
    }

    public function aggregateId(): string
    {
        return $this->questionId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.survey.question.unpublished';
    }
}
