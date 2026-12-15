<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Member\UseCase\Command;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\Port\MemberUserbarStorageInterface;
use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\Port\MemberUserbarValidatorInterface;
use App\Application\Member\UseCase\Command\ReplaceMemberUserbar\ReplaceMemberUserbarCommand;
use App\Application\Member\UseCase\Command\ReplaceMemberUserbar\ReplaceMemberUserbarCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\FileInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Event\MemberUserbarReplacedEvent;
use App\Domain\Member\Exception\InvalidMemberUserbarException;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReplaceMemberUserbarTest extends TestCase
{
    private const string ACCOUNT = '550e8400-e29b-41d4-a716-446655440000';

    private const string PREVIOUS = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.gif';

    private const string STORED = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png';

    private MemberRepositoryInterface&MockObject $repository;

    private MemberUserbarValidatorInterface&MockObject $validator;

    private MemberUserbarStorageInterface&MockObject $storage;

    private DomainEventBusInterface&MockObject $eventBus;

    private ReplaceMemberUserbarCommandHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MemberRepositoryInterface::class);
        $this->validator = $this->createMock(MemberUserbarValidatorInterface::class);
        $this->storage = $this->createMock(MemberUserbarStorageInterface::class);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $urls = $this->createStub(MemberUserbarUrlResolverInterface::class);
        $clock = $this->createStub(ClockInterface::class);
        $transactional = $this->createStub(TransactionalInterface::class);

        $urls->method('resolve')->willReturnCallback(static fn (?string $name): ?string => null === $name ? null : '/userbar/' . $name);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15 10:00:00'));
        $transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());

        $this->handler = new ReplaceMemberUserbarCommandHandler(
            $this->repository,
            $this->validator,
            $this->storage,
            $urls,
            $clock,
            $transactional,
            $this->eventBus,
        );
    }

    public function testHandleStoresTheNewUserbarAndRemovesThePreviousOneAfterTheCommit(): void
    {
        $member = $this->member(MemberStatus::Active);
        $this->validator->expects($this->once())->method('validate');
        $this->storage->expects($this->once())->method('store')->willReturn(self::STORED);
        $this->storage->expects($this->once())->method('remove')->with(self::PREVIOUS);
        $this->repository->method('findByUserAccountId')->willReturn($member);
        $this->repository->expects($this->once())->method('save')->with($member);
        $this->eventBus->expects($this->once())->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof MemberUserbarReplacedEvent));

        $item = $this->handler->handle(new ReplaceMemberUserbarCommand(self::ACCOUNT, $this->createStub(FileInterface::class)));

        $this->assertSame(self::STORED, $member->getUserbarName());
        $this->assertSame('/userbar/' . self::STORED, $item->userbarUrl);
    }

    public function testAnInvalidFileIsNeverStored(): void
    {
        $this->validator->expects($this->once())->method('validate')->willThrowException(InvalidMemberUserbarException::wrongDimensions(350, 19));
        $this->storage->expects($this->never())->method('store');
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(InvalidMemberUserbarException::class);

        $this->handler->handle(new ReplaceMemberUserbarCommand(self::ACCOUNT, $this->createStub(FileInterface::class)));
    }

    public function testAMissingMemberRemovesTheFileJustStored(): void
    {
        $this->validator->expects($this->once())->method('validate');
        $this->storage->method('store')->willReturn(self::STORED);
        $this->storage->expects($this->once())->method('remove')->with(self::STORED);
        $this->repository->method('findByUserAccountId')->willReturn($this->member(MemberStatus::Deleted));
        $this->repository->expects($this->never())->method('save');
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(MemberNotFoundException::class);

        $this->handler->handle(new ReplaceMemberUserbarCommand(self::ACCOUNT, $this->createStub(FileInterface::class)));
    }

    public function testAFailedSaveRemovesTheFileJustStoredAndKeepsThePreviousOne(): void
    {
        $this->validator->expects($this->once())->method('validate');
        $this->storage->method('store')->willReturn(self::STORED);
        $this->storage->expects($this->once())->method('remove')->with(self::STORED);
        $this->repository->method('findByUserAccountId')->willReturn($this->member(MemberStatus::Active));
        $this->repository->expects($this->once())->method('save')->willThrowException(new RuntimeException('database down'));
        $this->eventBus->expects($this->never())->method('publishAll');

        $this->expectException(RuntimeException::class);

        $this->handler->handle(new ReplaceMemberUserbarCommand(self::ACCOUNT, $this->createStub(FileInterface::class)));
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
            userbarName: MemberStatus::Active === $status ? self::PREVIOUS : null,
        );
    }
}
