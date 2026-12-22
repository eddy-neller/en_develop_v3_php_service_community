<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\ReadModel\ContactList;
use App\Application\Contact\UseCase\Query\DisplayListContact\DisplayListContactQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\State\Contact\ContactSentCollectionProvider;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ContactSentCollectionProviderTest extends TestCase
{
    use ContactStateTestTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProvideDispatchesTheBoxTheStateAndThePageAndExposesTotals(): void
    {
        $request = new Request();

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ContactList {
                $this->assertInstanceOf(DisplayListContactQuery::class, $query);
                $this->assertSame(self::REQUESTER_ID, $query->memberId);
                $this->assertSame(DisplayListContactQuery::BOX_SENT, $query->box);
                $this->assertSame(['asked'], $query->states);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);

                return new ContactList(items: [$this->createContactItem()], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider()->provide($this->operation, [], [
            'filters' => ['state' => 'asked', 'page' => '2', 'itemsPerPage' => '5'],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame(self::CONTACT_ID, $resources[0]->id);
        $this->assertSame('alice', $resources[0]->requester['username']);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideStateFilters(): iterable
    {
        yield 'one state' => ['asked', ['asked']];
        yield 'several states' => [['asked', 'ignored'], ['asked', 'ignored']];
        yield 'values that are not strings are dropped' => [['asked', ['ignored'], 3], ['asked']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideStateFilters')]
    public function testProvideAcceptsOneOrSeveralStates(mixed $state, array $expected): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query) use ($expected): ContactList {
                $this->assertInstanceOf(DisplayListContactQuery::class, $query);
                $this->assertSame($expected, $query->states);

                return new ContactList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->provider()->provide($this->operation, [], ['filters' => ['state' => $state]]);
    }

    public static function provideMissingFilters(): iterable
    {
        yield 'absent' => [[]];
        yield 'not strings' => [['state' => 2, 'page' => 2]];
        yield 'filters not an array' => ['invalid'];
    }

    #[DataProvider('provideMissingFilters')]
    public function testProvideLeavesMissingFiltersToTheUseCase(mixed $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): ContactList {
                $this->assertInstanceOf(DisplayListContactQuery::class, $query);
                $this->assertSame([], $query->states);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);

                return new ContactList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider()->provide($this->operation, [], ['filters' => $filters]));
    }

    private function provider(): ContactSentCollectionProvider
    {
        return new ContactSentCollectionProvider($this->queryBus, new ContactResourcePresenter(), $this->currentMember());
    }
}
