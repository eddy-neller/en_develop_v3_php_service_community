<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Command;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Command\UpdateSite\UpdateSiteCommand;
use App\Application\Portfolio\UseCase\Command\UpdateSite\UpdateSiteCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Event\SitePublishedEvent;
use App\Domain\Portfolio\Event\SiteRevisedEvent;
use App\Domain\Portfolio\Event\SiteUnpublishedEvent;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\Exception\SiteTitleAlreadyUsedException;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Tests\Application\Unit\Portfolio\SiteFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class UpdateSiteTest extends TestCase
{
    use SiteFactoryTrait;

    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SiteRepositoryInterface&Stub $repository;

    private SiteImageUrlResolverInterface&Stub $imageUrlResolver;

    private SlugGeneratorInterface&Stub $slugGenerator;

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(SiteRepositoryInterface::class);
        $this->imageUrlResolver = $this->createStub(SiteImageUrlResolverInterface::class);
        $this->slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleRenamesTheSiteAndItsSlug(): void
    {
        $now = new DateTimeImmutable('2025-02-01 10:00:00');
        $site = $this->createSite(imageName: 'abc.png');
        $this->slugGenerator = $this->createMock(SlugGeneratorInterface::class);
        $slugGenerator = $this->slugGenerator;
        $slugGenerator->expects($this->once())
            ->method('generate')
            ->with('Concours Outre-mer')
            ->willReturn(Slug::fromString('concours-outre-mer'));
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('findById')->willReturn($site);
        $repository->expects($this->once())
            ->method('isTitleOrSlugTaken')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->callback(static fn (SiteId $id): bool => $id->equals(SiteId::fromString(self::SITE_ID))),
            )
            ->willReturn(false);
        $repository->expects($this->once())->method('save')->with($site);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SiteRevisedEvent));
        $this->imageUrlResolver->method('resolve')->willReturn('/uploads/images/community/site/abc.png');

        $item = $this->handler($now)->handle(new UpdateSiteCommand(siteId: self::SITE_ID, title: 'Concours Outre-mer'));

        $this->assertSame('Concours Outre-mer', $item->title);
        $this->assertSame('concours-outre-mer', $item->slug);
        $this->assertSame('/uploads/images/community/site/abc.png', $item->imageUrl);
        $this->assertSame($now, $item->updatedAt);
    }

    public function testHandleUnpublishesTheSiteWithoutTouchingTheTitle(): void
    {
        $this->slugGenerator = $this->createMock(SlugGeneratorInterface::class);
        $slugGenerator = $this->slugGenerator;
        $slugGenerator->expects($this->never())->method('generate');
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createSite());
        $repository->expects($this->never())->method('isTitleOrSlugTaken');
        $repository->expects($this->once())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SiteUnpublishedEvent));

        $item = $this->handler()->handle(new UpdateSiteCommand(siteId: self::SITE_ID, published: false));

        $this->assertFalse($item->published);
    }

    public function testHandlePublishesAnUnpublishedSite(): void
    {
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createSite(published: false));
        $repository->expects($this->never())->method('isTitleOrSlugTaken');
        $repository->expects($this->once())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SitePublishedEvent));

        $item = $this->handler()->handle(new UpdateSiteCommand(siteId: self::SITE_ID, published: true));

        $this->assertTrue($item->published);
    }

    public function testHandleReplacesTheTranslations(): void
    {
        $this->repository->method('findById')->willReturn($this->createSite());

        $item = $this->handler()->handle(new UpdateSiteCommand(
            siteId: self::SITE_ID,
            description: ['en' => 'A new description.'],
        ));

        $this->assertSame(['en' => 'A new description.'], $item->description);
    }

    public function testHandleThrowsWhenTheTitleIsTakenByAnotherSite(): void
    {
        $this->slugGenerator->method('generate')->willReturn(Slug::fromString('nasdy'));
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createSite());
        $repository->expects($this->once())->method('isTitleOrSlugTaken')->willReturn(true);
        $repository->expects($this->never())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');

        $this->expectException(SiteTitleAlreadyUsedException::class);

        $this->handler()->handle(new UpdateSiteCommand(siteId: self::SITE_ID, title: 'Nasdy'));
    }

    public function testHandleThrowsWhenSiteNotFound(): void
    {
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $this->expectException(SiteNotFoundException::class);

        $this->handler()->handle(new UpdateSiteCommand(siteId: self::SITE_ID, technology: 'Symfony'));
    }

    private function handler(DateTimeImmutable $now = new DateTimeImmutable('2025-02-01 10:00:00')): UpdateSiteCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        return new UpdateSiteCommandHandler(
            $this->repository,
            $this->imageUrlResolver,
            $this->slugGenerator,
            $clock,
            $transactional,
            $this->eventBus,
        );
    }
}
