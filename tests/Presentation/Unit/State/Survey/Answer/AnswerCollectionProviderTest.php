<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Answer;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Application\Survey\UseCase\Query\DisplayQuestion\DisplayQuestionQuery;
use App\Presentation\Survey\ApiResource\SurveyAnswerResource;
use App\Presentation\Survey\State\Answer\AnswerCollectionProvider;
use App\Tests\Presentation\Unit\State\Survey\SurveyItemFactoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnswerCollectionProviderTest extends TestCase
{
    use SurveyItemFactoryTrait;

    /**
     * @return iterable<string, array{mixed, list<string>}>
     */
    public static function provideOrders(): iterable
    {
        yield 'display order by default' => [null, [self::ANSWER_A, self::ANSWER_B]];
        yield 'ascending' => [['ordre' => 'asc'], [self::ANSWER_A, self::ANSWER_B]];
        yield 'descending' => [['ordre' => 'desc'], [self::ANSWER_B, self::ANSWER_A]];
        yield 'another field' => [['title' => 'desc'], [self::ANSWER_A, self::ANSWER_B]];
    }

    /**
     * @param list<string> $expectedIds
     */
    #[DataProvider('provideOrders')]
    public function testProvideListsTheAnswersOfTheRequestedQuestion(mixed $order, array $expectedIds): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): QuestionItem {
                $this->assertInstanceOf(DisplayQuestionQuery::class, $query);
                $this->assertSame(self::QUESTION_ID, $query->questionId);
                $this->assertTrue($query->includeUnpublished);

                return $this->createQuestionItem();
            });

        $answers = new AnswerCollectionProvider($queryBus, $this->presenter(true), $this->reader(true))->provide(
            $this->createStub(Operation::class),
            [],
            ['filters' => ['question' => self::QUESTION_ID, 'order' => $order]],
        );

        $this->assertSame($expectedIds, array_map(static fn (SurveyAnswerResource $answer): string => $answer->id, $answers));
        $this->assertSame('PHP', $answers['desc' === ($order['ordre'] ?? null) ? 1 : 0]->title);
        $this->assertSame(self::QUESTION_ID, $answers[0]->questionId);
    }

    /**
     * Sans question, la query reçoit un identifiant vide : c'est elle qui le refuse (422).
     */
    public function testProvideAsksForAnEmptyQuestionWhenNoneIsGiven(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): QuestionItem {
                $this->assertInstanceOf(DisplayQuestionQuery::class, $query);
                $this->assertSame('', $query->questionId);
                $this->assertFalse($query->includeUnpublished);

                return $this->createQuestionItem();
            });

        new AnswerCollectionProvider($queryBus, $this->presenter(), $this->reader())
            ->provide($this->createStub(Operation::class), [], ['filters' => 'not an array']);
    }
}
