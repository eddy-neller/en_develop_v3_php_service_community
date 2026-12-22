<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\UpdatePartner\UpdatePartnerCommand;
use App\Application\Partner\UseCase\Command\UpdatePartner\UpdatePartnerCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Event\PartnerOwnerChangedEvent;
use App\Domain\Partner\Event\PartnerPublishedEvent;
use App\Domain\Partner\Event\PartnerRevisedEvent;
use App\Domain\Partner\Event\PartnerUnpublishedEvent;
use App\Domain\Partner\Exception\PartnerImageRequiredException;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\Exception\PartnerTitleAlreadyUsedException;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class UpdatePartnerTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string NEW_OWNER_ID = '550e8400-e29b-41d4-a716-446655440022';

    private PartnerRepositoryInterface&Stub $repository;

    private SlugGeneratorInterface&Stub $slugGenerator;

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(PartnerRepositoryInterface::class);
        $this->slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleRenamesThePartnerAndItsSlug(): void
    {
        $now = new DateTimeImmutable('2026-02-01 10:00:00');
        $partner = $this->createPartner(imageName: 'abc.png');
        $this->slugGenerator = $this->createMock(SlugGeneratorInterface::class);
        $slugGenerator = $this->slugGenerator;
        $slugGenerator->expects($this->once())
            ->method('generate')
            ->with('Café Noir')
            ->willReturn(Slug::fromString('cafe-noir'));
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('findById')->willReturn($partner);
        $repository->expects($this->once())
            ->method('isTitleOrSlugTaken')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->callback(static fn (PartnerId $id): bool => $id->equals(PartnerId::fromString(self::PARTNER_ID))),
            )
            ->willReturn(false);
        $repository->expects($this->once())->method('save')->with($partner);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerRevisedEvent));

        $item = $this->handler($now)->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, title: 'Café Noir'));

        $this->assertSame('Café Noir', $item->title);
        $this->assertSame('cafe-noir', $item->slug);
        $this->assertSame('abc.png', $item->imageName);
        $this->assertSame($now, $item->updatedAt);
    }

    public function testHandleUnpublishesThePartnerWithoutTouchingTheTitle(): void
    {
        $this->slugGenerator = $this->createMock(SlugGeneratorInterface::class);
        $slugGenerator = $this->slugGenerator;
        $slugGenerator->expects($this->never())->method('generate');
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createPartner());
        $repository->expects($this->never())->method('isTitleOrSlugTaken');
        $repository->expects($this->once())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerUnpublishedEvent));

        $item = $this->handler()->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, published: false));

        $this->assertFalse($item->published);
    }

    public function testHandlePublishesAnUnpublishedPartner(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createPartner(published: false, imageName: '0123456789abcdef0123456789abcdef.png'));
        $repository->expects($this->never())->method('isTitleOrSlugTaken');
        $repository->expects($this->once())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerPublishedEvent));

        $item = $this->handler()->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, published: true));

        $this->assertTrue($item->published);
    }

    public function testHandleRefusesToPublishAPartnerWithoutImage(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createPartner(published: false));
        $repository->expects($this->never())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');

        $this->expectException(PartnerImageRequiredException::class);

        $this->handler()->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, published: true));
    }

    public function testHandleReplacesTheTranslations(): void
    {
        $this->repository->method('findById')->willReturn($this->createPartner());

        $item = $this->handler()->handle(new UpdatePartnerCommand(
            partnerId: self::PARTNER_ID,
            description: ['en' => 'A new description.'],
        ));

        $this->assertSame(['en' => 'A new description.'], $item->description);
    }

    public function testHandleHandsAPartnerLeftWithoutOwnerOverToAnotherAccount(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createPartner(ownerId: null));
        $repository->expects($this->never())->method('isTitleOrSlugTaken');
        $repository->expects($this->once())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerOwnerChangedEvent));

        $item = $this->handler()->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, ownerId: self::NEW_OWNER_ID));

        $this->assertSame(self::NEW_OWNER_ID, $item->ownerId);
    }

    public function testHandleThrowsWhenTheTitleIsTakenByAnotherPartner(): void
    {
        $this->slugGenerator->method('generate')->willReturn(Slug::fromString('nasdy'));
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($this->createPartner());
        $repository->expects($this->once())->method('isTitleOrSlugTaken')->willReturn(true);
        $repository->expects($this->never())->method('save');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');

        $this->expectException(PartnerTitleAlreadyUsedException::class);

        $this->handler()->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, title: 'Nasdy'));
    }

    public function testHandleThrowsWhenPartnerNotFound(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $this->expectException(PartnerNotFoundException::class);

        $this->handler()->handle(new UpdatePartnerCommand(partnerId: self::PARTNER_ID, url: 'https://www.cafe-noir.fr'));
    }

    private function handler(DateTimeImmutable $now = new DateTimeImmutable('2026-02-01 10:00:00')): UpdatePartnerCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        return new UpdatePartnerCommandHandler(
            $this->repository,
            $this->slugGenerator,
            $clock,
            $transactional,
            $this->eventBus,
        );
    }
}
