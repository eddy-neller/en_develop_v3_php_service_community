<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\CreatePartner\CreatePartnerCommand;
use App\Application\Partner\UseCase\Command\CreatePartner\CreatePartnerCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Event\PartnerCreatedEvent;
use App\Domain\Partner\Exception\InvalidPartnerOwnerException;
use App\Domain\Partner\Exception\InvalidPartnerUrlException;
use App\Domain\Partner\Exception\PartnerTitleAlreadyUsedException;
use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CreatePartnerTest extends TestCase
{
    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private PartnerRepositoryInterface&Stub $repository;

    private TransactionalInterface&Stub $transactional;

    private DomainEventBusInterface&Stub $eventBus;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(PartnerRepositoryInterface::class);
        $this->transactional = $this->createStub(TransactionalInterface::class);
        $this->transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
    }

    public function testHandleCreatesAnUnpublishedPartner(): void
    {
        $now = new DateTimeImmutable('2026-01-01 10:00:00');
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->expects($this->once())->method('nextIdentity')->willReturn(PartnerId::fromString(self::PARTNER_ID));
        $repository->expects($this->once())
            ->method('isTitleOrSlugTaken')
            ->with(
                $this->callback(static fn (PartnerTitle $title): bool => 'Café Crème' === $title->toString()),
                $this->callback(static fn (Slug $slug): bool => 'cafe-creme' === $slug->toString()),
            )
            ->willReturn(false);
        $repository->expects($this->once())
            ->method('add')
            ->with($this->callback(static fn (Partner $partner): bool => !$partner->isPublished()));
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerCreatedEvent));

        $item = $this->handler($now)->handle($this->command());

        $this->assertSame(self::PARTNER_ID, $item->id);
        $this->assertSame(self::OWNER_ID, $item->ownerId);
        $this->assertSame('cafe-creme', $item->slug);
        $this->assertSame(0, $item->clickCount);
        $this->assertFalse($item->published);
        $this->assertNull($item->imageName);
        $this->assertSame($now, $item->createdAt);
    }

    public function testHandleRequiresAnOwner(): void
    {
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $transactional = $this->transactional;
        $transactional->expects($this->never())->method('transactional');

        $this->expectException(InvalidPartnerOwnerException::class);
        $this->expectExceptionMessage('The owner of the partner is required.');

        $this->handler()->handle($this->command(ownerId: null));
    }

    public function testHandleThrowsWhenTheTitleIsTaken(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('nextIdentity')->willReturn(PartnerId::fromString(self::PARTNER_ID));
        $repository->expects($this->once())->method('isTitleOrSlugTaken')->willReturn(true);
        $repository->expects($this->never())->method('add');
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->never())->method('publishAll');

        $this->expectException(PartnerTitleAlreadyUsedException::class);

        $this->handler()->handle($this->command());
    }

    public function testHandleRejectsAnInvalidUrlBeforeAnyTransaction(): void
    {
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $transactional = $this->transactional;
        $transactional->expects($this->never())->method('transactional');

        $this->expectException(InvalidPartnerUrlException::class);

        $this->handler()->handle(new CreatePartnerCommand(
            ownerId: self::OWNER_ID,
            title: 'Café Crème',
            url: 'ftp://www.cafe-creme.fr',
            description: ['en' => 'A coffee shop.'],
        ));
    }

    private function handler(DateTimeImmutable $now = new DateTimeImmutable('2026-01-01 10:00:00')): CreatePartnerCommandHandler
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturn(Slug::fromString('cafe-creme'));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now);

        return new CreatePartnerCommandHandler($this->repository, $slugGenerator, $clock, $this->transactional, $this->eventBus);
    }

    private function command(?string $ownerId = self::OWNER_ID): CreatePartnerCommand
    {
        return new CreatePartnerCommand(
            ownerId: $ownerId,
            title: 'Café Crème',
            url: 'https://www.cafe-creme.fr',
            description: ['en' => 'A coffee shop.', 'fr' => 'Un café.'],
        );
    }
}
