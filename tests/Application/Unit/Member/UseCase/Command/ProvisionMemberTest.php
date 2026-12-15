<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Command;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\UseCase\Command\ProvisionMember\ProvisionMemberCommand;
use App\Application\Member\UseCase\Command\ProvisionMember\ProvisionMemberCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Event\MemberProvisionedEvent;
use App\Domain\Member\Event\MemberRenamedEvent;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ProvisionMemberTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private MemberRepositoryInterface&MockObject $repository;

    private DomainEventBusInterface&MockObject $eventBus;

    private ProvisionMemberCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MemberRepositoryInterface::class);
        $clock = $this->createStub(ClockInterface::class);
        $transactional = $this->createStub(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15 10:00:00'));

        $this->handler = new ProvisionMemberCommandHandler($this->repository, $clock, $transactional, $this->eventBus);
    }

    public function testHandleProvisionsAnUnknownAccountWithItsUsername(): void
    {
        $this->repository->expects($this->once())->method('findByUserAccountId')->willReturn(null);
        $this->repository->expects($this->once())->method('add')->with($this->callback(
            static fn (Member $member): bool => self::ACCOUNT === $member->getUserAccountId()->toString()
                && 'venom' === $member->getUsername()?->toString()
                && $member->getUsernameAsOf()?->getTimestamp() === new DateTimeImmutable('2026-12-15T08:00:00+00:00')->getTimestamp(),
        ));
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberProvisionedEvent));

        // L'instant de l'emetteur, offset compris : 09:00 a `+01:00`, soit 08:00 UTC.
        $this->handler->handle(new ProvisionMemberCommand(self::ACCOUNT, 'venom', '2026-12-15T09:00:00+01:00'));
    }

    public function testHandleProvisionsWithoutUsernameWhenTheEmitterDoesNotPublishIt(): void
    {
        $this->repository->method('findByUserAccountId')->willReturn(null);
        $this->repository->expects($this->once())->method('add')
            ->with($this->callback(static fn (Member $member): bool => !$member->getUsername() instanceof MemberUsername));
        $this->eventBus->expects($this->once())->method('publishAll');

        $this->handler->handle(new ProvisionMemberCommand(self::ACCOUNT, null, '2026-12-15T09:00:00+00:00'));
    }

    public function testHandleOnlyTeachesTheUsernameToAnExistingMember(): void
    {
        $member = $this->existing(null, null);
        $this->repository->method('findByUserAccountId')->willReturn($member);
        $this->repository->expects($this->never())->method('add');
        $this->repository->expects($this->once())->method('save')->with($member);
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberRenamedEvent));

        $this->handler->handle(new ProvisionMemberCommand(self::ACCOUNT, 'venom', '2026-12-15T09:00:00+00:00'));

        $this->assertSame('venom', $member->getUsername()?->toString());
    }

    public function testHandleLeavesAnExistingMemberAloneWithoutUsername(): void
    {
        $this->repository->method('findByUserAccountId')->willReturn($this->existing('venom', '2026-12-14 09:00:00'));
        $this->repository->expects($this->never())->method('add');
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->once())->method('publishAll')->with([]);

        $this->handler->handle(new ProvisionMemberCommand(self::ACCOUNT, null, '2026-12-15T09:00:00+00:00'));
    }

    public function testHandleNeverRevivesATombstone(): void
    {
        $tombstone = Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            null,
            null,
            MemberStatus::Deleted,
            new DateTimeImmutable('2026-12-14 09:00:00'),
            new DateTimeImmutable('2026-12-14 09:00:00'),
        );
        $this->repository->method('findByUserAccountId')->willReturn($tombstone);
        $this->repository->expects($this->never())->method('add');
        $this->eventBus->expects($this->once())->method('publishAll')->with([]);

        $this->handler->handle(new ProvisionMemberCommand(self::ACCOUNT, 'venom', '2026-12-15T09:00:00+00:00'));

        $this->assertTrue($tombstone->isDeleted());
        $this->assertNull($tombstone->getUsername());
    }

    private function existing(?string $username, ?string $asOf): Member
    {
        return Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            null === $username ? null : MemberUsername::fromString($username),
            null === $asOf ? null : new DateTimeImmutable($asOf),
            MemberStatus::Active,
            new DateTimeImmutable('2026-12-14 09:00:00'),
            new DateTimeImmutable('2026-12-14 09:00:00'),
        );
    }
}
