<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Command;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\UseCase\Command\RenameMember\RenameMemberCommand;
use App\Application\Member\UseCase\Command\RenameMember\RenameMemberCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\Exception\InvalidMemberUsernameException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class RenameMemberTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private MemberRepositoryInterface&MockObject $repository;

    private DomainEventBusInterface&MockObject $eventBus;

    private RenameMemberCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MemberRepositoryInterface::class);
        $clock = $this->createStub(ClockInterface::class);
        $transactional = $this->createStub(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15 10:00:00'));

        $this->handler = new RenameMemberCommandHandler($this->repository, $clock, $transactional, $this->eventBus);
    }

    public function testHandleRenamesAnExistingMember(): void
    {
        $member = $this->existing('venom', '2026-12-14 09:00:00');
        $this->repository->method('findByUserAccountId')->willReturn($member);
        $this->repository->expects($this->once())->method('save')->with($member);
        $this->repository->expects($this->never())->method('add');
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberRenamedEvent));

        $this->handler->handle(new RenameMemberCommand(self::ACCOUNT, 'eddy', '2026-12-15T09:00:00+00:00'));

        $this->assertSame('eddy', $member->getUsername()?->toString());
    }

    public function testHandleIgnoresARenameOlderThanTheKnownUsername(): void
    {
        $member = $this->existing('eddy', '2026-12-15 09:00:00');
        $this->repository->expects($this->once())->method('findByUserAccountId')->willReturn($member);
        $this->eventBus->expects($this->once())->method('publishAll')->with([]);

        $this->handler->handle(new RenameMemberCommand(self::ACCOUNT, 'venom', '2026-12-14T09:00:00+00:00'));

        $this->assertSame('eddy', $member->getUsername()?->toString());
    }

    public function testHandleProvisionsAMemberWhenTheRenameArrivesFirst(): void
    {
        $this->repository->method('findByUserAccountId')->willReturn(null);
        $this->repository->expects($this->once())->method('add')
            ->with($this->callback(static fn (Member $member): bool => 'eddy' === $member->getUsername()?->toString()));
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberProvisionedEvent));

        $this->handler->handle(new RenameMemberCommand(self::ACCOUNT, 'eddy', '2026-12-15T09:00:00+00:00'));
    }

    public function testHandleRejectsAnEmptyUsernameBeforeTouchingTheRepository(): void
    {
        $this->repository->expects($this->never())->method('findByUserAccountId');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(InvalidMemberUsernameException::class);

        $this->handler->handle(new RenameMemberCommand(self::ACCOUNT, ' ', '2026-12-15T09:00:00+00:00'));
    }

    private function existing(string $username, string $asOf): Member
    {
        return Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            MemberUsername::fromString($username),
            new DateTimeImmutable($asOf),
            MemberStatus::Active,
            new DateTimeImmutable('2026-12-14 09:00:00'),
            new DateTimeImmutable('2026-12-14 09:00:00'),
        );
    }
}
