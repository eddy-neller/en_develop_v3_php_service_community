<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Query;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Query\DisplaySite\DisplaySiteQuery;
use App\Application\Portfolio\UseCase\Query\DisplaySite\DisplaySiteQueryHandler;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Tests\Application\Unit\Portfolio\SiteFactoryTrait;
use PHPUnit\Framework\TestCase;

final class DisplaySiteTest extends TestCase
{
    use SiteFactoryTrait;

    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testHandleReturnsThePublishedSiteWithItsImageUrl(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findById')
            ->with($this->callback(static fn (SiteId $id): bool => $id->equals(SiteId::fromString(self::SITE_ID))))
            ->willReturn($this->createSite(imageName: 'abc.png'));
        $resolver = $this->createMock(SiteImageUrlResolverInterface::class);
        $resolver->expects($this->once())
            ->method('resolve')
            ->with('abc.png')
            ->willReturn('/uploads/images/community/site/abc.png');

        $item = new DisplaySiteQueryHandler($repository, $resolver)->handle(new DisplaySiteQuery(self::SITE_ID));

        $this->assertSame(self::SITE_ID, $item->id);
        $this->assertSame('Concours Outremer', $item->title);
        $this->assertSame('2011-03-31', $item->date);
        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $item->role);
        $this->assertSame(42, $item->clickCount);
        $this->assertSame('/uploads/images/community/site/abc.png', $item->imageUrl);
    }

    public function testHandleHidesAnUnpublishedSiteFromVisitors(): void
    {
        $repository = $this->createStub(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createSite(published: false));
        $resolver = $this->createMock(SiteImageUrlResolverInterface::class);
        $resolver->expects($this->never())->method('resolve');

        $this->expectException(SiteNotFoundException::class);

        new DisplaySiteQueryHandler($repository, $resolver)->handle(new DisplaySiteQuery(self::SITE_ID));
    }

    public function testHandleShowsAnUnpublishedSiteToAnAdministrator(): void
    {
        $repository = $this->createStub(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn($this->createSite(published: false));

        $item = new DisplaySiteQueryHandler($repository, $this->createStub(SiteImageUrlResolverInterface::class))
            ->handle(new DisplaySiteQuery(self::SITE_ID, includeUnpublished: true));

        $this->assertFalse($item->published);
    }

    public function testHandleThrowsWhenSiteNotFound(): void
    {
        $repository = $this->createStub(SiteRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);

        $this->expectException(SiteNotFoundException::class);

        new DisplaySiteQueryHandler($repository, $this->createStub(SiteImageUrlResolverInterface::class))
            ->handle(new DisplaySiteQuery(self::SITE_ID));
    }

    public function testCacheKeyDependsOnVisibility(): void
    {
        $this->assertSame('portfolio-site-item-' . self::SITE_ID . '-published', new DisplaySiteQuery(self::SITE_ID)->cacheKey());
        $this->assertSame('portfolio-site-item-' . self::SITE_ID . '-all', new DisplaySiteQuery(self::SITE_ID, true)->cacheKey());
    }

    public function testCacheMetadata(): void
    {
        $query = new DisplaySiteQuery(self::SITE_ID);

        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['portfolio-sites'], $query->cacheTags());
    }
}
