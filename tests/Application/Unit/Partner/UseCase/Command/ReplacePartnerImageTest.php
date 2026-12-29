<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerImageStorageInterface;
use App\Application\Partner\Port\PartnerImageValidatorInterface;
use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\ReplacePartnerImage\ReplacePartnerImageCommand;
use App\Application\Partner\UseCase\Command\ReplacePartnerImage\ReplacePartnerImageCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\FileInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Partner\Event\PartnerImageReplacedEvent;
use App\Domain\Partner\Exception\InvalidPartnerImageException;
use App\Domain\Partner\Exception\PartnerImageEditDeniedException;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Tests\Application\Unit\Partner\PartnerFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ReplacePartnerImageTest extends TestCase
{
    use PartnerFactoryTrait;

    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private PartnerRepositoryInterface&Stub $repository;

    private PartnerImageValidatorInterface&Stub $imageValidator;

    private PartnerImageStorageInterface&Stub $imageStorage;

    private TransactionalInterface&Stub $transactional;

    private DomainEventBusInterface&Stub $eventBus;

    private FileInterface&Stub $file;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(PartnerRepositoryInterface::class);
        $this->imageValidator = $this->createStub(PartnerImageValidatorInterface::class);
        $this->imageStorage = $this->createStub(PartnerImageStorageInterface::class);
        $this->transactional = $this->createStub(TransactionalInterface::class);
        $this->transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
        $this->file = $this->createStub(FileInterface::class);
    }

    public function testHandleStoresTheImageAndRemovesThePreviousOne(): void
    {
        $partner = $this->createPartner(imageName: 'old.png');
        $this->imageValidator = $this->createMock(PartnerImageValidatorInterface::class);
        $imageValidator = $this->imageValidator;
        $imageValidator->expects($this->once())->method('validate')->with($this->file);
        $this->imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->expects($this->once())->method('store')->with($this->file)->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('old.png');
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findByIdForUpdate')->willReturn($partner);
        $repository->expects($this->once())->method('save')->with($partner);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof PartnerImageReplacedEvent));

        $item = $this->handler()->handle($this->command());

        $this->assertSame('new.png', $item->imageName);
        $this->assertSame('new.png', $partner->getImageName());
    }

    public function testHandleRemovesNothingForAFirstImage(): void
    {
        $this->repository->method('findByIdForUpdate')->willReturn($this->createPartner());
        $this->imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->never())->method('remove');

        $this->handler()->handle($this->command());
    }

    public function testHandleRejectsAnInvalidImageBeforeStoringIt(): void
    {
        $this->imageValidator->method('validate')->willThrowException(InvalidPartnerImageException::missing());
        $this->imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->expects($this->never())->method('store');
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $transactional = $this->transactional;
        $transactional->expects($this->never())->method('transactional');

        $this->expectException(InvalidPartnerImageException::class);

        $this->handler()->handle($this->command());
    }

    public function testHandleRemovesTheStoredImageWhenThePartnerIsMissing(): void
    {
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findByIdForUpdate')->willReturn(null);
        $repository->expects($this->never())->method('save');
        $this->imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('new.png');

        $this->expectException(PartnerNotFoundException::class);

        $this->handler()->handle($this->command());
    }

    public function testHandleLetsTheOwnerIllustrateAPendingPartner(): void
    {
        $partner = $this->createPartner(published: false);
        $this->repository->method('findByIdForUpdate')->willReturn($partner);
        $this->imageStorage->method('store')->willReturn('new.png');

        $this->handler()->handle($this->command(isAdministrator: false));

        $this->assertSame('new.png', $partner->getImageName());
    }

    public function testHandleRemovesTheStoredImageWhenTheOwnerMayNoLongerChangeIt(): void
    {
        $partner = $this->createPartner(imageName: 'old.png');
        $this->repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findByIdForUpdate')->willReturn($partner);
        $repository->expects($this->never())->method('save');
        $this->imageStorage = $this->createMock(PartnerImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('new.png');

        $this->expectException(PartnerImageEditDeniedException::class);

        $this->handler()->handle($this->command(isAdministrator: false));
    }

    private function command(bool $isAdministrator = true): ReplacePartnerImageCommand
    {
        return new ReplacePartnerImageCommand(self::PARTNER_ID, self::OWNER_ID, $isAdministrator, $this->file);
    }

    private function handler(): ReplacePartnerImageCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-02-01 10:00:00'));

        return new ReplacePartnerImageCommandHandler(
            $this->repository,
            $this->imageValidator,
            $this->imageStorage,
            $clock,
            $this->transactional,
            $this->eventBus,
        );
    }
}
