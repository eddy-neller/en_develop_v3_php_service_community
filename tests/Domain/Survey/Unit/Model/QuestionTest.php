<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\Model;

use App\Domain\SharedKernel\ValueObject\Slug;
use App\Domain\Survey\Event\QuestionCreatedEvent;
use App\Domain\Survey\Event\QuestionDeletedEvent;
use App\Domain\Survey\Event\QuestionPublishedEvent;
use App\Domain\Survey\Event\QuestionRevisedEvent;
use App\Domain\Survey\Event\QuestionUnpublishedEvent;
use App\Domain\Survey\Exception\InvalidAnswerListException;
use App\Domain\Survey\Exception\SurveyAnswersFrozenException;
use App\Domain\Survey\Model\Answer;
use App\Domain\Survey\Model\Question;
use App\Domain\Survey\ValueObject\AnswerDraft;
use App\Domain\Survey\ValueObject\AnswerId;
use App\Domain\Survey\ValueObject\AnswerTitle;
use App\Domain\Survey\ValueObject\QuestionId;
use App\Domain\Survey\ValueObject\QuestionTitle;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class QuestionTest extends TestCase
{
    private const string QUESTION_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string ANSWER_A = '550e8400-e29b-41d4-a716-4466554400a1';

    private const string ANSWER_B = '550e8400-e29b-41d4-a716-4466554400b2';

    private const string ANSWER_C = '550e8400-e29b-41d4-a716-4466554400c3';

    private const string FOREIGN_ANSWER = '550e8400-e29b-41d4-a716-4466554400f9';

    public function testCreateBuildsAnUnpublishedQuestionWithItsAnswersInOrder(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');

        $question = Question::create(
            QuestionId::fromString(self::QUESTION_ID),
            QuestionTitle::fromString('Votre langage préféré ?'),
            Slug::fromString('votre-langage-prefere'),
            [$this->fresh(self::ANSWER_A, 'PHP'), $this->fresh(self::ANSWER_B, 'Python')],
            $now,
        );

        $this->assertSame(self::QUESTION_ID, $question->getId()->toString());
        $this->assertSame('Votre langage préféré ?', $question->getTitle()->toString());
        $this->assertSame('votre-langage-prefere', $question->getSlug()->toString());
        $this->assertFalse($question->isPublished());
        $this->assertSame([[self::ANSWER_A, 'PHP', 0], [self::ANSWER_B, 'Python', 0]], $this->describe($question));
        $this->assertSame(0, $question->getVoteCount());
        $this->assertFalse($question->hasVotes());
        $this->assertSame($now, $question->getCreatedAt());
        $this->assertSame($now, $question->getUpdatedAt());

        $events = $question->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(QuestionCreatedEvent::class, $events[0]);
        $this->assertSame(self::QUESTION_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }

    public function testCreateRefusesTooFewAnswers(): void
    {
        $this->expectException(InvalidAnswerListException::class);
        $this->expectExceptionMessage('A question must have at least 2 answers.');

        $this->createQuestion([$this->fresh(self::ANSWER_A, 'PHP')]);
    }

    public function testCreateAcceptsTheBoundsOfTheAnswerCount(): void
    {
        $this->assertCount(2, $this->createQuestion($this->freshAnswers(2))->getAnswers());
        $this->assertCount(8, $this->createQuestion($this->freshAnswers(8))->getAnswers());
    }

    public function testCreateRefusesTooManyAnswers(): void
    {
        $this->expectException(InvalidAnswerListException::class);
        $this->expectExceptionMessage('A question cannot have more than 8 answers.');

        $this->createQuestion($this->freshAnswers(9));
    }

    public function testCreateRefusesTwoAnswersThatOnlyDifferByCase(): void
    {
        $this->expectException(InvalidAnswerListException::class);
        $this->expectExceptionMessage('Two answers of a question cannot have the same title.');

        $this->createQuestion([$this->fresh(self::ANSWER_A, 'Oui'), $this->fresh(self::ANSWER_B, 'oui')]);
    }

    public function testCreateRefusesAnExistingAnswer(): void
    {
        $this->expectException(InvalidAnswerListException::class);
        $this->expectExceptionMessage(sprintf('The answer "%s" does not belong to this question.', self::FOREIGN_ANSWER));

        $this->createQuestion([$this->fresh(self::ANSWER_A, 'PHP'), $this->existing(self::FOREIGN_ANSWER, 'Python')]);
    }

    public function testReconstituteRestoresTheStateAndSumsTheVotesWithoutEvents(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');

        $question = $this->reconstituteQuestion(votesA: 3, votesB: 4, published: true, createdAt: $createdAt, updatedAt: $updatedAt);

        $this->assertTrue($question->isPublished());
        $this->assertSame([[self::ANSWER_A, 'PHP', 3], [self::ANSWER_B, 'Python', 4]], $this->describe($question));
        $this->assertSame(7, $question->getVoteCount());
        $this->assertTrue($question->hasVotes());
        $this->assertSame($createdAt, $question->getCreatedAt());
        $this->assertSame($updatedAt, $question->getUpdatedAt());
        $this->assertSame([], $question->getDomainEvents());
    }

    public function testReviseChangesTheTitleAndItsSlug(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        $question = $this->reconstituteQuestion(createdAt: $createdAt);

        $question->revise(QuestionTitle::fromString('Votre framework ?'), Slug::fromString('votre-framework'), null, $now);

        $this->assertSame('Votre framework ?', $question->getTitle()->toString());
        $this->assertSame('votre-framework', $question->getSlug()->toString());
        $this->assertSame([[self::ANSWER_A, 'PHP', 0], [self::ANSWER_B, 'Python', 0]], $this->describe($question));
        $this->assertSame($createdAt, $question->getCreatedAt());
        $this->assertSame($now, $question->getUpdatedAt());
        $this->assertRecorded($question, QuestionRevisedEvent::class, $now);
    }

    public function testReviseReplacesTheAnswersBeforeAnyVote(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        $question = $this->reconstituteQuestion();

        // B remonte et change d'intitulé, A disparaît, C arrive.
        $question->revise(null, null, [$this->existing(self::ANSWER_B, 'Python 3'), $this->fresh(self::ANSWER_C, 'Go')], $now);

        $this->assertSame([[self::ANSWER_B, 'Python 3', 0], [self::ANSWER_C, 'Go', 0]], $this->describe($question));
        $this->assertSame('Votre langage préféré ?', $question->getTitle()->toString());
        $this->assertSame($now, $question->getUpdatedAt());
        $this->assertRecorded($question, QuestionRevisedEvent::class, $now);
    }

    public function testReviseAddsAnAnswerAtTheEndBeforeAnyVote(): void
    {
        $question = $this->reconstituteQuestion();

        $question->revise(null, null, [$this->existing(self::ANSWER_A, 'PHP'), $this->existing(self::ANSWER_B, 'Python'), $this->fresh(self::ANSWER_C, 'Go')], new DateTimeImmutable());

        $this->assertSame([[self::ANSWER_A, 'PHP', 0], [self::ANSWER_B, 'Python', 0], [self::ANSWER_C, 'Go', 0]], $this->describe($question));
    }

    public function testReviseRefusesToChangeTheAnswersOnceVoted(): void
    {
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');
        $question = $this->reconstituteQuestion(votesA: 1, updatedAt: $updatedAt);

        try {
            $question->revise(
                QuestionTitle::fromString('Votre framework ?'),
                Slug::fromString('votre-framework'),
                [$this->existing(self::ANSWER_A, 'PHP'), $this->fresh(self::ANSWER_C, 'Go')],
                new DateTimeImmutable('2026-12-18 10:00:00'),
            );
            $this->fail('Frozen answers must not change.');
        } catch (SurveyAnswersFrozenException $exception) {
            $this->assertSame('The answers of a question cannot change once someone has voted.', $exception->getMessage());
        }

        // Refusée en bloc : même l'intitulé, valide, n'a pas changé.
        $this->assertSame('Votre langage préféré ?', $question->getTitle()->toString());
        $this->assertSame([[self::ANSWER_A, 'PHP', 1], [self::ANSWER_B, 'Python', 0]], $this->describe($question));
        $this->assertSame($updatedAt, $question->getUpdatedAt());
        $this->assertSame([], $question->getDomainEvents());
    }

    public function testReviseRefusesToReorderOrRenameFrozenAnswers(): void
    {
        $question = $this->reconstituteQuestion(votesB: 2);

        $this->expectException(SurveyAnswersFrozenException::class);

        $question->revise(null, null, [$this->existing(self::ANSWER_B, 'Python'), $this->existing(self::ANSWER_A, 'PHP')], new DateTimeImmutable());
    }

    public function testReviseAcceptsTheSameAnswersOnceVotedAndStillChangesTheTitle(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        $question = $this->reconstituteQuestion(votesA: 5);

        $question->revise(
            QuestionTitle::fromString('Votre framework ?'),
            Slug::fromString('votre-framework'),
            [$this->existing(self::ANSWER_A, '  PHP '), $this->existing(self::ANSWER_B, 'Python')],
            $now,
        );

        $this->assertSame('Votre framework ?', $question->getTitle()->toString());
        $this->assertSame([[self::ANSWER_A, 'PHP', 5], [self::ANSWER_B, 'Python', 0]], $this->describe($question));
        $this->assertRecorded($question, QuestionRevisedEvent::class, $now);
    }

    public function testReviseWithoutChangeRecordsNothing(): void
    {
        $updatedAt = new DateTimeImmutable('2025-06-01 10:00:00');
        $question = $this->reconstituteQuestion(updatedAt: $updatedAt);

        $question->revise(
            QuestionTitle::fromString('Votre langage préféré ?'),
            Slug::fromString('votre-langage-prefere'),
            [$this->existing(self::ANSWER_A, 'PHP'), $this->existing(self::ANSWER_B, 'Python')],
            new DateTimeImmutable('2026-12-18 10:00:00'),
        );

        $this->assertSame($updatedAt, $question->getUpdatedAt());
        $this->assertSame([], $question->getDomainEvents());
    }

    public function testReviseRefusesAnAnswerOfAnotherQuestion(): void
    {
        $this->expectException(InvalidAnswerListException::class);
        $this->expectExceptionMessage(sprintf('The answer "%s" does not belong to this question.', self::FOREIGN_ANSWER));

        $this->reconstituteQuestion()->revise(null, null, [$this->existing(self::ANSWER_A, 'PHP'), $this->existing(self::FOREIGN_ANSWER, 'Go')], new DateTimeImmutable());
    }

    public function testReviseRefusesTheSameAnswerTwice(): void
    {
        $this->expectException(InvalidAnswerListException::class);
        $this->expectExceptionMessage(sprintf('The answer "%s" is listed more than once.', self::ANSWER_A));

        $this->reconstituteQuestion()->revise(null, null, [$this->existing(self::ANSWER_A, 'PHP'), $this->existing(self::ANSWER_A, 'Go')], new DateTimeImmutable());
    }

    public function testReviseRefusesAnInvalidListEvenOnceVoted(): void
    {
        $this->expectException(InvalidAnswerListException::class);

        $this->reconstituteQuestion(votesA: 1)->revise(null, null, [$this->existing(self::ANSWER_A, 'PHP')], new DateTimeImmutable());
    }

    public function testReviseRefusesATitleWithoutItsSlug(): void
    {
        $this->expectException(LogicException::class);

        $this->reconstituteQuestion()->revise(QuestionTitle::fromString('Votre framework ?'), null, null, new DateTimeImmutable());
    }

    public function testPublishAndUnpublishRecordTheirFactOnce(): void
    {
        $publishedAt = new DateTimeImmutable('2026-12-18 10:00:00');
        $unpublishedAt = new DateTimeImmutable('2026-12-19 10:00:00');
        $question = $this->reconstituteQuestion();

        $question->publish($publishedAt);
        $question->publish(new DateTimeImmutable('2026-12-18 11:00:00'));

        $this->assertTrue($question->isPublished());
        $this->assertSame($publishedAt, $question->getUpdatedAt());
        $this->assertRecorded($question, QuestionPublishedEvent::class, $publishedAt);

        $question->clearDomainEvents();
        $question->unpublish($unpublishedAt);
        $question->unpublish(new DateTimeImmutable('2026-12-19 11:00:00'));

        $this->assertFalse($question->isPublished());
        $this->assertSame($unpublishedAt, $question->getUpdatedAt());
        $this->assertRecorded($question, QuestionUnpublishedEvent::class, $unpublishedAt);
    }

    public function testDeleteRecordsTheFact(): void
    {
        $now = new DateTimeImmutable('2026-12-18 10:00:00');
        $question = $this->reconstituteQuestion();

        $question->delete($now);

        $this->assertRecorded($question, QuestionDeletedEvent::class, $now);
    }

    public function testAnUnpublishedQuestionIsVisibleToTheAdministratorOnly(): void
    {
        $unpublished = $this->reconstituteQuestion();
        $published = $this->reconstituteQuestion(published: true);

        $this->assertFalse($unpublished->isVisibleTo(false));
        $this->assertTrue($unpublished->isVisibleTo(true));
        $this->assertTrue($published->isVisibleTo(false));
        $this->assertTrue($published->isVisibleTo(true));
    }

    /**
     * @param list<AnswerDraft> $answers
     */
    private function createQuestion(array $answers): Question
    {
        return Question::create(
            QuestionId::fromString(self::QUESTION_ID),
            QuestionTitle::fromString('Votre langage préféré ?'),
            Slug::fromString('votre-langage-prefere'),
            $answers,
            new DateTimeImmutable('2026-12-18 10:00:00'),
        );
    }

    private function reconstituteQuestion(
        int $votesA = 0,
        int $votesB = 0,
        bool $published = false,
        DateTimeImmutable $createdAt = new DateTimeImmutable('2025-01-01 10:00:00'),
        DateTimeImmutable $updatedAt = new DateTimeImmutable('2025-01-01 10:00:00'),
    ): Question {
        return Question::reconstitute(
            QuestionId::fromString(self::QUESTION_ID),
            QuestionTitle::fromString('Votre langage préféré ?'),
            Slug::fromString('votre-langage-prefere'),
            $published,
            [
                Answer::reconstitute(AnswerId::fromString(self::ANSWER_A), AnswerTitle::fromString('PHP'), $votesA),
                Answer::reconstitute(AnswerId::fromString(self::ANSWER_B), AnswerTitle::fromString('Python'), $votesB),
            ],
            $createdAt,
            $updatedAt,
        );
    }

    private function fresh(string $id, string $title): AnswerDraft
    {
        return AnswerDraft::fresh(AnswerId::fromString($id), AnswerTitle::fromString($title));
    }

    private function existing(string $id, string $title): AnswerDraft
    {
        return AnswerDraft::existing(AnswerId::fromString($id), AnswerTitle::fromString($title));
    }

    /**
     * @return list<AnswerDraft>
     */
    private function freshAnswers(int $count): array
    {
        $answers = [];
        for ($i = 1; $i <= $count; ++$i) {
            $answers[] = $this->fresh(sprintf('550e8400-e29b-41d4-a716-%012d', $i), 'Réponse ' . $i);
        }

        return $answers;
    }

    /**
     * @return list<array{string, string, int}>
     */
    private function describe(Question $question): array
    {
        return array_map(
            static fn (Answer $answer): array => [$answer->getId()->toString(), $answer->getTitle()->toString(), $answer->getVoteCount()],
            $question->getAnswers(),
        );
    }

    /**
     * @param class-string $eventClass
     */
    private function assertRecorded(Question $question, string $eventClass, DateTimeImmutable $now): void
    {
        $events = $question->getDomainEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf($eventClass, $events[0]);
        $this->assertSame(self::QUESTION_ID, $events[0]->aggregateId());
        $this->assertSame($now, $events[0]->occurredOn());
    }
}
