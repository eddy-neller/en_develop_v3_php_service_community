<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Survey\UseCase\Query;

use App\Application\Survey\Port\QuestionRepositoryInterface;
use App\Application\Survey\UseCase\Query\DisplayListQuestion\DisplayListQuestionQuery;
use App\Application\Survey\UseCase\Query\DisplayListQuestion\DisplayListQuestionQueryHandler;
use App\Tests\Application\Unit\Survey\QuestionFactoryTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListQuestionTest extends TestCase
{
    use QuestionFactoryTrait;

    public function testHandleListsTheNewestFirstByDefault(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(false, null, null, ['createdAt' => 'DESC'], 1, 30)
            ->willReturn(['items' => [$this->createQuestion()], 'totalItems' => 1, 'totalPages' => 1]);

        $list = new DisplayListQuestionQueryHandler($repository)->handle(new DisplayListQuestionQuery());

        $this->assertCount(1, $list->items);
        $this->assertSame(self::QUESTION_ID, $list->items[0]->id);
        $this->assertSame(7, $list->items[0]->voteCount);
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandlePassesTheReaderFilterOrderAndPage(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(true, false, 'Café', ['nbVote' => 'ASC'], 2, 5)
            ->willReturn(['items' => [], 'totalItems' => 6, 'totalPages' => 2]);

        $list = new DisplayListQuestionQueryHandler($repository)->handle(new DisplayListQuestionQuery(
            page: '2',
            itemsPerPage: '5',
            orderBy: ['nbVote' => 'ASC'],
            published: false,
            includeUnpublished: true,
            search: ' Café ',
        ));

        $this->assertSame([], $list->items);
        $this->assertSame(6, $list->totalItems);
    }

    public function testABlankSearchIsIgnored(): void
    {
        $repository = $this->createMock(QuestionRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(false, null, null, ['createdAt' => 'DESC'], 1, 30)
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        new DisplayListQuestionQueryHandler($repository)->handle(new DisplayListQuestionQuery(search: '  '));
    }
}
