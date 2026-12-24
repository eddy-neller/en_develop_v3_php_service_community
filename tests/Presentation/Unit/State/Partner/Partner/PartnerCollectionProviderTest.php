<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Partner\Partner;

use ApiPlatform\Metadata\Operation;
use App\Application\Partner\ReadModel\PartnerList;
use App\Application\Partner\UseCase\Query\DisplayListPartner\DisplayListPartnerQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Partner\State\Partner\PartnerCollectionProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class PartnerCollectionProviderTest extends TestCase
{
    use PartnerItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Operation&MockObject $operation;

    private PartnerCollectionProvider $provider;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->provider = $this->provider($this->reader());
    }

    public function testProvideDispatchesPaginationOrderAndFilterAndExposesTotals(): void
    {
        $request = $this->requestIn('fr');

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PartnerList {
                $this->assertInstanceOf(DisplayListPartnerQuery::class, $query);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                // Dans l'ordre des champs triables, pas dans celui de la requête (CollectionParameterNormalizerTrait).
                $this->assertSame(['title' => 'ASC', 'nbClic' => 'DESC'], $query->orderBy);
                $this->assertFalse($query->published);
                $this->assertSame('café', $query->search);
                $this->assertSame(self::OTHER_ID, $query->viewerId);
                $this->assertTrue($query->includeUnpublished);

                return new PartnerList(items: [$this->createPartnerItem(published: false)], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider($this->reader(self::OTHER_ID, true))->provide($this->operation, [], [
            'filters' => [
                'page' => '2',
                'itemsPerPage' => '5',
                'order' => ['title' => 'asc', 'nbClic' => 'desc', 'url' => 'asc'],
                'published' => 'false',
                'q' => 'café',
            ],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame('Un café.', $resources[0]->description);
        $this->assertFalse($resources[0]->published);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideIgnoredFilters(): iterable
    {
        yield 'absent' => [[]];
        yield 'not a boolean' => [['published' => 'maybe']];
        yield 'not a string' => [['published' => ['true'], 'q' => ['café']]];
    }

    /**
     * @param array<string, mixed> $filters
     */
    #[DataProvider('provideIgnoredFilters')]
    public function testProvideIgnoresInvalidFilters(array $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PartnerList {
                $this->assertInstanceOf(DisplayListPartnerQuery::class, $query);
                $this->assertNull($query->published);
                $this->assertNull($query->search);
                $this->assertNull($query->viewerId);
                $this->assertFalse($query->includeUnpublished);

                return new PartnerList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => $filters]));
    }

    public function testProvideKeepsOnlyKnownSortDirections(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PartnerList {
                $this->assertInstanceOf(DisplayListPartnerQuery::class, $query);
                $this->assertSame(['createdAt' => 'DESC'], $query->orderBy, 'Une direction inconnue ou non textuelle est ignorée, pas transmise.');

                return new PartnerList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->provider->provide($this->operation, [], [
            'filters' => ['order' => ['title' => 'sideways', 'createdAt' => ' desc ', 'nbClic' => ['asc']]],
        ]);
    }

    public function testProvideIgnoresFiltersThatAreNotAnArray(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): PartnerList {
                $this->assertInstanceOf(DisplayListPartnerQuery::class, $query);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);
                $this->assertSame([], $query->orderBy);

                return new PartnerList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => 'invalid']));
    }

    private function provider(PartnerReader $reader): PartnerCollectionProvider
    {
        return new PartnerCollectionProvider($this->queryBus, $this->presenter($reader), $reader);
    }
}
