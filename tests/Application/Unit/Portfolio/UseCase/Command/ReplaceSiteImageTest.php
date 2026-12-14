<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Command;

use App\Application\Portfolio\Port\SiteImageStorageInterface;
use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\Port\SiteImageValidatorInterface;
use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Command\ReplaceSiteImage\ReplaceSiteImageCommand;
use App\Application\Portfolio\UseCase\Command\ReplaceSiteImage\ReplaceSiteImageCommandHandler;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\FileInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Portfolio\Event\SiteImageReplacedEvent;
use App\Domain\Portfolio\Exception\InvalidSiteImageException;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Tests\Application\Unit\Portfolio\SiteFactoryTrait;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ReplaceSiteImageTest extends TestCase
{
    use SiteFactoryTrait;

    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SiteRepositoryInterface&Stub $repository;

    private SiteImageValidatorInterface&Stub $imageValidator;

    private SiteImageStorageInterface&Stub $imageStorage;

    private SiteImageUrlResolverInterface&Stub $imageUrlResolver;

    private TransactionalInterface&Stub $transactional;

    private DomainEventBusInterface&Stub $eventBus;

    private FileInterface&Stub $file;

    protected function setUp(): void
    {
        $this->repository = $this->createStub(SiteRepositoryInterface::class);
        $this->imageValidator = $this->createStub(SiteImageValidatorInterface::class);
        $this->imageStorage = $this->createStub(SiteImageStorageInterface::class);
        $this->imageUrlResolver = $this->createStub(SiteImageUrlResolverInterface::class);
        $this->transactional = $this->createStub(TransactionalInterface::class);
        $this->transactional->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $this->eventBus = $this->createStub(DomainEventBusInterface::class);
        $this->file = $this->createStub(FileInterface::class);
    }

    public function testHandleStoresTheImageAndRemovesThePreviousOne(): void
    {
        $site = $this->createSite(imageName: 'old.png');
        $this->imageValidator = $this->createMock(SiteImageValidatorInterface::class);
        $imageValidator = $this->imageValidator;
        $imageValidator->expects($this->once())->method('validate')->with($this->file);
        $this->imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->expects($this->once())->method('store')->with($this->file)->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('old.png');
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn($site);
        $repository->expects($this->once())->method('save')->with($site);
        $this->eventBus = $this->createMock(DomainEventBusInterface::class);
        $eventBus = $this->eventBus;
        $eventBus->expects($this->once())
            ->method('publishAll')
            ->with($this->callback(static fn (array $events): bool => 1 === count($events) && $events[0] instanceof SiteImageReplacedEvent));
        $this->imageUrlResolver = $this->createMock(SiteImageUrlResolverInterface::class);
        $imageUrlResolver = $this->imageUrlResolver;
        $imageUrlResolver->expects($this->once())
            ->method('resolve')
            ->with('new.png')
            ->willReturn('/uploads/images/community/site/new.png');

        $item = $this->handler()->handle(new ReplaceSiteImageCommand(self::SITE_ID, $this->file));

        $this->assertSame('/uploads/images/community/site/new.png', $item->imageUrl);
        $this->assertSame('new.png', $site->getImageName());
    }

    public function testHandleRemovesNothingForAFirstImage(): void
    {
        $this->repository->method('findById')->willReturn($this->createSite());
        $this->imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->never())->method('remove');

        $this->handler()->handle(new ReplaceSiteImageCommand(self::SITE_ID, $this->file));
    }

    public function testHandleRejectsAnInvalidImageBeforeStoringIt(): void
    {
        $this->imageValidator->method('validate')->willThrowException(InvalidSiteImageException::missing());
        $this->imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->expects($this->never())->method('store');
        $this->transactional = $this->createMock(TransactionalInterface::class);
        $transactional = $this->transactional;
        $transactional->expects($this->never())->method('transactional');

        $this->expectException(InvalidSiteImageException::class);

        $this->handler()->handle(new ReplaceSiteImageCommand(self::SITE_ID, $this->file));
    }

    public function testHandleRemovesTheStoredImageWhenTheSiteIsMissing(): void
    {
        $this->repository = $this->createMock(SiteRepositoryInterface::class);
        $repository = $this->repository;
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');
        $this->imageStorage = $this->createMock(SiteImageStorageInterface::class);
        $imageStorage = $this->imageStorage;
        $imageStorage->method('store')->willReturn('new.png');
        $imageStorage->expects($this->once())->method('remove')->with('new.png');

        $this->expectException(SiteNotFoundException::class);

        $this->handler()->handle(new ReplaceSiteImageCommand(self::SITE_ID, $this->file));
    }

    private function handler(): ReplaceSiteImageCommandHandler
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2025-02-01 10:00:00'));

        return new ReplaceSiteImageCommandHandler(
            $this->repository,
            $this->imageValidator,
            $this->imageStorage,
            $this->imageUrlResolver,
            $clock,
            $this->transactional,
            $this->eventBus,
        );
    }
}
