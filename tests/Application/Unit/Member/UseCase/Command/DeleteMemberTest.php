<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Command;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\Port\MemberUserbarStorageInterface;
use App\Application\Member\UseCase\Command\DeleteMember\DeleteMemberCommand;
use App\Application\Member\UseCase\Command\DeleteMember\DeleteMemberCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Event\MemberDeletedEvent;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DeleteMemberTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private MemberRepositoryInterface&MockObject $repository;

    private DomainEventBusInterface&MockObject $eventBus;

    private MemberUserbarStorageInterface&MockObject $userbarStorage;

    private DeleteMemberCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MemberRepositoryInterface::class);
        $clock = $this->createStub(ClockInterface::class);
        $transactional = $this->createStub(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $this->userbarStorage = $this->createMock(MemberUserbarStorageInterface::class);

        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15 10:00:00'));

        $this->handler = new DeleteMemberCommandHandler($this->repository, $this->userbarStorage, $clock, $transactional, $this->eventBus);
    }

    public function testHandleTurnsAnExistingMemberIntoATombstone(): void
    {
        $this->userbarStorage->expects($this->never())->method('remove');
        $member = Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            MemberUsername::fromString('venom'),
            new DateTimeImmutable('2026-12-14 09:00:00'),
            MemberStatus::Active,
            new DateTimeImmutable('2026-12-14 09:00:00'),
            new DateTimeImmutable('2026-12-14 09:00:00'),
        );
        $this->repository->method('findByUserAccountIdForUpdate')->willReturn($member);
        $this->repository->expects($this->once())->method('save')->with($member);
        $this->repository->expects($this->never())->method('add');
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberDeletedEvent));

        $this->handler->handle(new DeleteMemberCommand(self::ACCOUNT));

        $this->assertTrue($member->isDeleted());
    }

    public function testHandleRemovesTheUserbarAfterTheDeletion(): void
    {
        $at = new DateTimeImmutable('2026-12-14 09:00:00');
        $member = Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            MemberUsername::fromString('venom'),
            $at,
            MemberStatus::Active,
            $at,
            $at,
            userbarName: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif',
        );
        $this->repository->method('findByUserAccountIdForUpdate')->willReturn($member);
        $this->repository->expects($this->once())->method('save');
        $this->eventBus->expects($this->once())->method('publishAll');
        $this->userbarStorage->expects($this->once())->method('remove')->with('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif');

        $this->handler->handle(new DeleteMemberCommand(self::ACCOUNT));

        $this->assertNull($member->getUserbarName());
    }

    public function testHandleLaysATombstoneWhenTheDeletionArrivesFirst(): void
    {
        $this->userbarStorage->expects($this->never())->method('remove');
        $this->repository->method('findByUserAccountIdForUpdate')->willReturn(null);
        $this->repository->expects($this->once())->method('add')
            ->with($this->callback(static fn (Member $member): bool => $member->isDeleted() && self::ACCOUNT === $member->getUserAccountId()->toString()));
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberDeletedEvent));

        $this->handler->handle(new DeleteMemberCommand(self::ACCOUNT));
    }

    public function testHandleIsIdempotentOnATombstone(): void
    {
        $this->userbarStorage->expects($this->never())->method('remove');
        $this->repository->expects($this->once())->method('findByUserAccountIdForUpdate')->willReturn(Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            null,
            null,
            MemberStatus::Deleted,
            new DateTimeImmutable('2026-12-14 09:00:00'),
            new DateTimeImmutable('2026-12-14 09:00:00'),
        ));
        $this->eventBus->expects($this->once())->method('publishAll')->with([]);

        $this->handler->handle(new DeleteMemberCommand(self::ACCOUNT));
    }
}
