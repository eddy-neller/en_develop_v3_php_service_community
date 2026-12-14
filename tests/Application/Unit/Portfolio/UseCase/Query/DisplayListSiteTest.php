<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Query;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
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
            ->with(true, ['date' => 'DESC'], 1, 30)
            ->willReturn(['items' => [$this->createSite(imageName: 'abc.png')], 'totalItems' => 1, 'totalPages' => 1]);
        $resolver = $this->createMock(SiteImageUrlResolverInterface::class);
        $resolver->expects($this->once())
            ->method('resolve')
            ->with('abc.png')
            ->willReturn('/uploads/images/community/site/abc.png');

        $list = new DisplayListSiteQueryHandler($repository, $resolver)->handle(new DisplayListSiteQuery());

        $this->assertCount(1, $list->items);
        $this->assertSame('/uploads/images/community/site/abc.png', $list->items[0]->imageUrl);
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

    public function testCacheKeyIsStableWhateverTheOrderOfSortFields(): void
    {
        $first = new DisplayListSiteQuery(orderBy: ['title' => 'ASC', 'date' => 'DESC']);
        $second = new DisplayListSiteQuery(orderBy: ['date' => 'DESC', 'title' => 'ASC']);

        $this->assertSame($first->cacheKey(), $second->cacheKey());
    }

    public function testCacheKeyDependsOnVisibility(): void
    {
        $this->assertNotSame(
            new DisplayListSiteQuery()->cacheKey(),
            new DisplayListSiteQuery(includeUnpublished: true)->cacheKey(),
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
    ): void {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('list')
            ->with($published, $orderBy, $page, $itemsPerPage)
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        $list = new DisplayListSiteQueryHandler($repository, $this->createStub(SiteImageUrlResolverInterface::class))->handle($query);

        $this->assertSame([], $list->items);
    }
}
