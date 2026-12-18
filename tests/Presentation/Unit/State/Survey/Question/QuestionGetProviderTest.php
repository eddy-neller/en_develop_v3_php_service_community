<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Question;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Application\Survey\UseCase\Query\DisplayQuestion\DisplayQuestionQuery;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Survey\State\Question\QuestionGetProvider;
use App\Tests\Presentation\Unit\State\Survey\SurveyItemFactoryTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class QuestionGetProviderTest extends TestCase
{
    use SurveyItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public static function provideReaders(): iterable
    {
        yield 'visitor' => [false, null];
        yield 'administrator' => [true, false];
    }

    /**
     * La query apprend si le lecteur voit les questions non publiées ; seul l'administrateur reçoit
     * `published`.
     */
    #[DataProvider('provideReaders')]
    public function testProvidePresentsTheQuestionWithItsAnswers(bool $isAdministrator, ?bool $shownPublication): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($isAdministrator): QuestionItem {
                $this->assertInstanceOf(DisplayQuestionQuery::class, $query);
                $this->assertSame(self::QUESTION_ID, $query->questionId);
                $this->assertSame($isAdministrator, $query->includeUnpublished);

                return $this->createQuestionItem(published: false);
            });

        $resource = new QuestionGetProvider($this->queryBus, $this->presenter($isAdministrator), $this->reader($isAdministrator))
            ->provide($this->operation, ['id' => self::QUESTION_ID]);

        $this->assertSame(self::QUESTION_ID, $resource->id);
        $this->assertSame('Votre langage préféré ?', $resource->title);
        $this->assertSame('votre-langage-prefere', $resource->slug);
        $this->assertSame(2, $resource->nbAnswer);
        $this->assertSame(7, $resource->nbVote);
        $this->assertSame($shownPublication, $resource->published);
        $this->assertSame([
            ['id' => self::ANSWER_A, 'title' => 'PHP', 'nbVote' => 3, 'ordre' => 0],
            ['id' => self::ANSWER_B, 'title' => 'Python', 'nbVote' => 4, 'ordre' => 1],
        ], $resource->answers);
        $this->assertSame('2026-01-02 10:00:00', $resource->updatedAt->format('Y-m-d H:i:s'));
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProvideThrowsOnInvalidId(array $uriVariables): void
    {
        $this->queryBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        new QuestionGetProvider($this->queryBus, $this->presenter(), $this->reader())->provide($this->operation, $uriVariables);
    }
}
