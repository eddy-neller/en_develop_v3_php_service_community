<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey\Question;

use ApiPlatform\Metadata\Operation;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Application\Survey\ReadModel\QuestionList;
use App\Application\Survey\UseCase\Query\DisplayListQuestion\DisplayListQuestionQuery;
use App\Presentation\Survey\State\Question\QuestionCollectionProvider;
use App\Tests\Presentation\Unit\State\Survey\SurveyItemFactoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class QuestionCollectionProviderTest extends TestCase
{
    use SurveyItemFactoryTrait;

    public function testProvideTranslatesTheFiltersAndExposesTheTotals(): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): QuestionList {
                $this->assertInstanceOf(DisplayListQuestionQuery::class, $query);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                $this->assertSame(['nbVote' => 'DESC'], $query->orderBy);
                $this->assertFalse($query->published);
                $this->assertSame('café', $query->search);
                $this->assertTrue($query->includeUnpublished);

                return new QuestionList([$this->createQuestionItem()], 6, 2);
            });
        $request = new Request();

        $items = new QuestionCollectionProvider($queryBus, $this->presenter(true), $this->reader(true))->provide(
            $this->createStub(Operation::class),
            [],
            [
                'filters' => ['page' => '2', 'itemsPerPage' => '5', 'order' => ['nbVote' => 'desc', 'author' => 'asc'], 'published' => 'false', 'q' => 'café'],
                'request' => $request,
            ],
        );

        $this->assertCount(1, $items);
        $this->assertSame(self::QUESTION_ID, $items[0]->id);
        $this->assertTrue($items[0]->published);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    /**
     * @return iterable<string, array{mixed, bool|null}>
     */
    public static function providePublishedFilters(): iterable
    {
        yield 'absent' => [null, null];
        yield 'true' => ['true', true];
        yield 'one' => ['1', true];
        yield 'zero' => ['0', false];
        yield 'not a boolean' => ['maybe', null];
        yield 'array' => [['true'], null];
    }

    #[DataProvider('providePublishedFilters')]
    public function testProvideReadsThePublishedFilterOrIgnoresIt(mixed $value, ?bool $expected): void
    {
        $queryBus = $this->createMock(QueryBusInterface::class);
        $queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($expected): QuestionList {
                $this->assertInstanceOf(DisplayListQuestionQuery::class, $query);
                $this->assertSame($expected, $query->published);
                $this->assertNull($query->search);
                $this->assertFalse($query->includeUnpublished);

                return new QuestionList([], 0, 0);
            });

        $filters = null === $value ? 'not an array' : ['published' => $value, 'q' => ['café']];

        $this->assertSame([], new QuestionCollectionProvider($queryBus, $this->presenter(), $this->reader())
            ->provide($this->createStub(Operation::class), [], ['filters' => $filters]));
    }
}
