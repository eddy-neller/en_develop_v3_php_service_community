<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use ApiPlatform\Metadata\Operation;
use App\Application\Portfolio\ReadModel\SiteList;
use App\Application\Portfolio\UseCase\Query\DisplayListSite\DisplayListSiteQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Portfolio\State\Site\SiteCollectionProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class SiteCollectionProviderTest extends TestCase
{
    use SiteItemFactoryTrait;

    private QueryBusInterface&MockObject $queryBus;

    private Security&Stub $security;

    private Operation&MockObject $operation;

    private SiteCollectionProvider $provider;

    protected function setUp(): void
    {
        $this->queryBus = $this->createMock(QueryBusInterface::class);
        $this->security = $this->createStub(Security::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->provider = new SiteCollectionProvider($this->queryBus, $this->presenter(), $this->security);
    }

    public function testProvideDispatchesPaginationOrderAndFilterAndExposesTotals(): void
    {
        $this->security->method('isGranted')->willReturn(true);
        $request = $this->requestIn('fr');

        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SiteList {
                $this->assertInstanceOf(DisplayListSiteQuery::class, $query);
                $this->assertSame('2', $query->page);
                $this->assertSame('5', $query->itemsPerPage);
                // Dans l'ordre de la requête, pas dans celui des champs triables (CollectionParameterNormalizerTrait).
                $this->assertSame(['nbClic' => 'DESC', 'title' => 'ASC'], $query->orderBy);
                $this->assertFalse($query->published);
                $this->assertTrue($query->includeUnpublished);
                $this->assertSame('outremer', $query->search);

                return new SiteList(items: [$this->createSiteItem(published: false)], totalItems: 6, totalPages: 2);
            });

        $resources = $this->provider->provide($this->operation, [], [
            'filters' => [
                'page' => '2',
                'itemsPerPage' => '5',
                'order' => ['nbClic' => 'desc', 'title' => 'asc', 'url' => 'asc'],
                'published' => 'false',
                'q' => 'outremer',
            ],
            'request' => $request,
        ]);

        $this->assertCount(1, $resources);
        $this->assertSame('Développeur', $resources[0]->role);
        $this->assertFalse($resources[0]->published);
        $this->assertSame(6, $request->attributes->get('_total_items'));
        $this->assertSame(2, $request->attributes->get('_total_pages'));
    }

    public static function provideIgnoredPublishedFilters(): iterable
    {
        yield 'absent' => [[]];
        yield 'not a boolean' => [['published' => 'maybe']];
        yield 'not a string' => [['published' => ['true']]];
    }

    /**
     * @param array<string, mixed> $filters
     */
    #[DataProvider('provideIgnoredPublishedFilters')]
    public function testProvideIgnoresAnInvalidPublishedFilter(array $filters): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SiteList {
                $this->assertInstanceOf(DisplayListSiteQuery::class, $query);
                $this->assertNull($query->published);
                $this->assertFalse($query->includeUnpublished);

                return new SiteList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => $filters]));
    }

    public function testProvideIgnoresASearchThatIsNotAString(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SiteList {
                $this->assertInstanceOf(DisplayListSiteQuery::class, $query);
                $this->assertNull($query->search);

                return new SiteList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => ['q' => ['outremer']]]));
    }

    public function testProvideKeepsOnlyKnownSortDirections(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SiteList {
                $this->assertInstanceOf(DisplayListSiteQuery::class, $query);
                $this->assertSame(['date' => 'DESC'], $query->orderBy, 'Une direction inconnue ou non textuelle est ignorée, pas transmise.');

                return new SiteList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->provider->provide($this->operation, [], [
            'filters' => ['order' => ['title' => 'sideways', 'date' => ' desc ', 'nbClic' => ['asc']]],
        ]);
    }

    public function testProvideIgnoresFiltersThatAreNotAnArray(): void
    {
        $this->queryBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($query): SiteList {
                $this->assertInstanceOf(DisplayListSiteQuery::class, $query);
                $this->assertNull($query->page);
                $this->assertNull($query->itemsPerPage);
                $this->assertSame([], $query->orderBy);

                return new SiteList(items: [], totalItems: 0, totalPages: 0);
            });

        $this->assertSame([], $this->provider->provide($this->operation, [], ['filters' => 'invalid']));
    }
}
