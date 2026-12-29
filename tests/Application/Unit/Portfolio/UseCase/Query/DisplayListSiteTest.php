<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Query;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Query\DisplayListSite\DisplayListSiteQuery;
use App\Application\Portfolio\UseCase\Query\DisplayListSite\DisplayListSiteQueryHandler;
use App\Tests\Application\Unit\Portfolio\SiteFactoryTrait;
use PHPUnit\Framework\TestCase;

final class DisplayListSiteTest extends TestCase
{
    use SiteFactoryTrait;

    public function testHandleListsPublishedSitesNewestFirstByDefault(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with(true, null, ['date' => 'DESC'], 1, 30)
            ->willReturn(['items' => [$this->createSite(imageName: 'abc.png')], 'totalItems' => 1, 'totalPages' => 1]);

        $list = new DisplayListSiteQueryHandler($repository)->handle(new DisplayListSiteQuery());

        $this->assertCount(1, $list->items);
        $this->assertSame('abc.png', $list->items[0]->imageName);
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandleIgnoresThePublishedFilterOfAVisitor(): void
    {
        $this->assertRepositoryListedWith(
            new DisplayListSiteQuery(page: '2', itemsPerPage: '5', orderBy: ['title' => 'ASC'], published: false),
            true,
            ['title' => 'ASC'],
            2,
            5,
        );
    }

    public function testHandleLetsAnAdministratorSeeEverySite(): void
    {
        $this->assertRepositoryListedWith(new DisplayListSiteQuery(includeUnpublished: true), null, ['date' => 'DESC'], 1, 30);
    }

    public function testHandleLetsAnAdministratorFilterUnpublishedSites(): void
    {
        $this->assertRepositoryListedWith(
            new DisplayListSiteQuery(published: false, includeUnpublished: true),
            false,
            ['date' => 'DESC'],
            1,
            30,
        );
    }

    public function testHandlePassesTheTrimmedSearch(): void
    {
        $this->assertRepositoryListedWith(new DisplayListSiteQuery(search: ' Outremer '), true, ['date' => 'DESC'], 1, 30, 'Outremer');
    }

    public function testHandleIgnoresABlankSearch(): void
    {
        $this->assertRepositoryListedWith(new DisplayListSiteQuery(search: '  '), true, ['date' => 'DESC'], 1, 30);
    }

    /**
     * Les mêmes champs dans un autre ordre donnent une autre liste : une clé commune servirait l'une
     * pour l'autre.
     */
    public function testCacheKeyDependsOnTheOrderOfSortFields(): void
    {
        $first = new DisplayListSiteQuery(orderBy: ['title' => 'ASC', 'date' => 'DESC']);
        $second = new DisplayListSiteQuery(orderBy: ['date' => 'DESC', 'title' => 'ASC']);

        $this->assertNotSame($first->cacheKey(), $second->cacheKey());
    }

    public function testCacheKeyDependsOnVisibility(): void
    {
        $this->assertNotSame(
            new DisplayListSiteQuery()->cacheKey(),
            new DisplayListSiteQuery(includeUnpublished: true)->cacheKey(),
        );
    }

    public function testCacheKeyDependsOnTheSearch(): void
    {
        $this->assertNotSame(
            new DisplayListSiteQuery()->cacheKey(),
            new DisplayListSiteQuery(search: 'outremer')->cacheKey(),
        );
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplayListSiteQuery();

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['portfolio-sites'], $query->cacheTags());
    }

    /**
     * @param array<string, 'ASC'|'DESC'> $orderBy
     */
    private function assertRepositoryListedWith(
        DisplayListSiteQuery $query,
        ?bool $published,
        array $orderBy,
        int $page,
        int $itemsPerPage,
        ?string $search = null,
    ): void {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with($published, $search, $orderBy, $page, $itemsPerPage)
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        $list = new DisplayListSiteQueryHandler($repository)->handle($query);

        $this->assertSame([], $list->items);
    }
}
