<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\Event;

use App\Domain\Survey\Event\QuestionCreatedEvent;
use App\Domain\Survey\Event\QuestionDeletedEvent;
use App\Domain\Survey\Event\QuestionPublishedEvent;
use App\Domain\Survey\Event\QuestionRevisedEvent;
use App\Domain\Survey\Event\QuestionUnpublishedEvent;
use App\Domain\Survey\Event\SurveyDomainEventInterface;
use App\Domain\Survey\ValueObject\QuestionId;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat commun des événements du contexte Survey : chacun désigne la question qui l'a émis,
 * porte l'instant du fait et garde son nom — l'outbox s'appuie dessus.
 *
 * Les événements sont construits dans le test, pas dans le fournisseur : PHPUnit ne mesure pas
 * la couverture pendant un `#[DataProvider]` (docs/coverage.md).
 */
final class SurveyDomainEventTest extends TestCase
{
    private const string AGGREGATE_ID = '550e8400-e29b-41d4-a716-446655440043';

    /**
     * @param Closure(QuestionId, DateTimeImmutable): SurveyDomainEventInterface $factory
     */
    #[DataProvider('events')]
    public function testEventDescribesTheFactOfItsAggregate(Closure $factory, string $expectedName): void
    {
        $questionId = QuestionId::fromString(self::AGGREGATE_ID);
        $occurredOn = new DateTimeImmutable('2026-12-18 10:00:00');

        $event = $factory($questionId, $occurredOn);

        $this->assertSame($questionId, $event->getQuestionId());
        $this->assertSame(self::AGGREGATE_ID, $event->aggregateId());
        $this->assertSame($occurredOn, $event->occurredOn());
        $this->assertSame($expectedName, $event->eventName());
        $this->assertNotSame('', $event->eventId());
    }

    /**
     * @return iterable<string, array{Closure(QuestionId, DateTimeImmutable): SurveyDomainEventInterface, string}>
     */
    public static function events(): iterable
    {
        yield 'created' => [static fn (QuestionId $id, DateTimeImmutable $at): SurveyDomainEventInterface => new QuestionCreatedEvent($id, $at), 'community.survey.question.created'];
        yield 'deleted' => [static fn (QuestionId $id, DateTimeImmutable $at): SurveyDomainEventInterface => new QuestionDeletedEvent($id, $at), 'community.survey.question.deleted'];
        yield 'published' => [static fn (QuestionId $id, DateTimeImmutable $at): SurveyDomainEventInterface => new QuestionPublishedEvent($id, $at), 'community.survey.question.published'];
        yield 'revised' => [static fn (QuestionId $id, DateTimeImmutable $at): SurveyDomainEventInterface => new QuestionRevisedEvent($id, $at), 'community.survey.question.revised'];
        yield 'unpublished' => [static fn (QuestionId $id, DateTimeImmutable $at): SurveyDomainEventInterface => new QuestionUnpublishedEvent($id, $at), 'community.survey.question.unpublished'];
    }
}
