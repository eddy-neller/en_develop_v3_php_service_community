<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Command;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\UseCase\Command\UpdateMemberProfile\UpdateMemberProfileCommand;
use App\Application\Member\UseCase\Command\UpdateMemberProfile\UpdateMemberProfileCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Event\MemberProfileUpdatedEvent;
use App\Domain\Member\Exception\InvalidMemberProfileException;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Tests\Application\Unit\Member\Double\InMemoryMemberForumPostCountReader;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class UpdateMemberProfileTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private MemberRepositoryInterface&MockObject $repository;

    private DomainEventBusInterface&MockObject $eventBus;

    private UpdateMemberProfileCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MemberRepositoryInterface::class);
        $clock = $this->createStub(ClockInterface::class);
        $transactional = $this->createStub(TransactionalInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);

        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15 10:00:00'));

        $this->handler = new UpdateMemberProfileCommandHandler($this->repository, $clock, $transactional, $this->eventBus, new InMemoryMemberForumPostCountReader([self::ACCOUNT => 3]));
    }

    public function testHandleMergesTheGivenFieldsAndPublishesTheFact(): void
    {
        $member = $this->member(MemberStatus::Active);
        $this->repository->method('findByUserAccountId')->willReturn($member);
        $this->repository->expects($this->once())->method('save')->with($member);
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberProfileUpdatedEvent));

        $item = $this->handler->handle(new UpdateMemberProfileCommand(self::ACCOUNT, city: '', job: 'Développeur'));

        $this->assertNull($item->city);
        $this->assertSame('Développeur', $item->job);
        $this->assertSame('Salut', $item->signature);
        $this->assertSame('venom', $item->username);
        $this->assertSame(3, $item->forumPostCount, 'La fiche rendue garde le nombre de messages du forum.');
    }

    public function testHandleRefusesAnUnknownMember(): void
    {
        $this->repository->method('findByUserAccountId')->willReturn(null);
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(MemberNotFoundException::class);

        $this->handler->handle(new UpdateMemberProfileCommand(self::ACCOUNT, city: 'Lyon'));
    }

    public function testHandleRefusesADeletedMember(): void
    {
        $this->repository->method('findByUserAccountId')->willReturn($this->member(MemberStatus::Deleted));
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(MemberNotFoundException::class);

        $this->handler->handle(new UpdateMemberProfileCommand(self::ACCOUNT, city: 'Lyon'));
    }

    public function testHandleRejectsAnInvalidProfileWithoutSaving(): void
    {
        $this->repository->method('findByUserAccountId')->willReturn($this->member(MemberStatus::Active));
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(InvalidMemberProfileException::class);

        $this->handler->handle(new UpdateMemberProfileCommand(self::ACCOUNT, city: 'P'));
    }

    private function member(MemberStatus $status): Member
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');

        return Member::reconstitute(
            UserAccountId::fromString(self::ACCOUNT),
            MemberUsername::fromString('venom'),
            $at,
            $status,
            $at,
            $at,
            MemberProfile::fromArray(['city' => 'Paris', 'signature' => 'Salut']),
        );
    }
}
