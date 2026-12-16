<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Command;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Command\CreateSite\CreateSiteCommand;
use App\Application\Portfolio\UseCase\Command\CreateSite\CreateSiteCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Event\SiteCreatedEvent;
use App\Domain\Portfolio\Event\SitePublishedEvent;
use App\Domain\Portfolio\Exception\InvalidSiteUrlException;
use App\Domain\Portfolio\Exception\SiteTitleAlreadyUsedException;
use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CreateSiteTest extends TestCase
{
    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SiteRepositoryInterface&Stub $repository;

    private TransactionalInterface&Stub $transactional;

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(SiteRepositoryInterface::class);
        $this->transactional = $this->createStub(TransactionalInterface::class);
        $this->transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleCreatesAnUnpublishedSite(): void
    {
        $now = new DateTimeImmutable('2025-01-01 10:00:00');
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('nextIdentity')->willReturn(SiteId::fromString(self::SITE_ID));
        $repository->expects($this->once())
            ->method('isTitleOrSlugTaken')
            ->with(
                $this->callback(static fn (SiteTitle $title): bool => 'Concours Outremer' === $title->toString()),
                $this->callback(static fn (Slug $slug): bool => 'concours-outremer' === $slug->toString()),
            )
            ->willReturn(false);
        $repository->expects($this->once())
            ->method('add')
            ->with($this->callback(static fn (Site $site): bool => !$site->isPublished()));
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SiteCreatedEvent));

        $item = $this->handler($now)->handle($this->command());

        $this->assertSame(self::SITE_ID, $item->id);
        $this->assertSame('concours-outremer', $item->slug);
        $this->assertSame('2011-03-31', $item->date);
        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $item->role);
        $this->assertSame(0, $item->clickCount);
        $this->assertFalse($item->published);
        $this->assertNull($item->imageName);
        $this->assertSame($now, $item->createdAt);
    }

    public function testHandlePublishesTheSiteWhenAsked(): void
    {
        $this->repository->method('nextIdentity')->willReturn(SiteId::fromString(self::SITE_ID));
        $this->repository->method('isTitleOrSlugTaken')->willReturn(false);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 2 === count($events)
                && $events[0] instanceof SiteCreatedEvent
                && $events[1] instanceof SitePublishedEvent));

        $item = $this->handler()->handle($this->command(published: true));

        $this->assertTrue($item->published);
    }

    public function testHandleThrowsWhenTheTitleIsTaken(): void
    {
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('nextIdentity')->willReturn(SiteId::fromString(self::SITE_ID));
        $repository->expects($this->once())->method('isTitleOrSlugTaken')->willReturn(true);
        $repository->expects($this->never())->method('add');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');

        $this->expectException(SiteTitleAlreadyUsedException::class);

        $this->handler()->handle($this->command());
    }

    public function testHandleRejectsAnInvalidUrlBeforeAnyTransaction(): void
    {
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $transactional = $this->transactional;
        $transactional->expects($this->never())->method('transactional');

        $this->expectException(InvalidSiteUrlException::class);

        $this->handler()->handle(new CreateSiteCommand(
            title: 'Concours Outremer',
            url: 'ftp://www.concours-outremer.org',
            date: '2011-03-31',
            role: ['en' => 'Developer'],
            technology: 'PHP, SQL',
            description: ['en' => 'A contest.'],
        ));
    }

    private function handler(DateTimeImmutable $now = new DateTimeImmutable('2025-01-01 10:00:00')): CreateSiteCommandHandler
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturn(Slug::fromString('concours-outremer'));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);

        return new CreateSiteCommandHandler($this->repository, $slugGenerator, $clock, $this->transactional, $this->eventBus);
    }

    private function command(bool $published = false): CreateSiteCommand
    {
        return new CreateSiteCommand(
            title: 'Concours Outremer',
            url: 'http://www.concours-outremer.org',
            date: '2011-03-31',
            role: ['en' => 'Developer', 'fr' => 'Développeur'],
            technology: 'PHP, SQL',
            description: ['en' => 'A contest.', 'fr' => 'Un concours.'],
            published: $published,
        );
    }
}
