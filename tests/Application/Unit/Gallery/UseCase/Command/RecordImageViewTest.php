<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery\UseCase\Command;

use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Gallery\UseCase\Command\RecordImageView\RecordImageViewCommand;
use App\Application\Gallery\UseCase\Command\RecordImageView\RecordImageViewCommandHandler;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Event\ImageViewedEvent;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Tests\Application\Unit\Gallery\GalleryIds;
use App\Tests\Application\Unit\Gallery\GalleryTestTrait;
use PHPUnit\Framework\TestCase;

final class RecordImageViewTest extends TestCase
{
    use GalleryTestTrait;

    protected function setUp(): void
    {
        $this->setUpGallery();
    }

    /**
     * Le fait part dans la même transaction que l'incrément : l'outbox ne garde une vue que si elle
     * a été comptée, et le `CacheInvalidationMiddleware` purge la galerie.
     */
    public function testAViewOfAKnownImageIsCountedAndPublishedInTheTransaction(): void
    {
        $image = $this->storeImage();
        $published = [];
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(function (callable $operation) use (&$published): mixed {
            $result = $operation();
            $published = $this->eventBus->published;

            return $result;
        });

        new RecordImageViewCommandHandler($this->images, $this->clock(), $transactional, $this->eventBus)
            ->handle(new RecordImageViewCommand(GalleryIds::IMAGE));

        $this->assertCount(1, $published, 'Le fait doit être publié dans la transaction.');
        $this->assertInstanceOf(ImageViewedEvent::class, $published[0]);
        $this->assertSame(GalleryIds::IMAGE, $published[0]->aggregateId());
        $this->assertEquals($this->now(), $published[0]->occurredOn());
        $this->assertSame([], $image->getDomainEvents());
    }

    public function testAViewOfAnUnknownImageIsRefused(): void
    {
        try {
            $this->handler()->handle(new RecordImageViewCommand(GalleryIds::IMAGE));
            self::fail('An unknown image should not be viewed.');
        } catch (ImageNotFoundException) {
            $this->assertSame([], $this->eventBus->published);
        }
    }

    /**
     * Supprimée entre la lecture et l'UPDATE : rien n'est compté, et le fait ne part pas.
     */
    public function testAViewOfAnImageDeletedMeanwhileIsRefused(): void
    {
        $images = $this->createStub(ImageRepositoryInterface::class);
        $images->method('findById')->willReturn($this->storeImage());
        $images->method('incrementViewCount')->willReturn(false);

        try {
            new RecordImageViewCommandHandler($images, $this->clock(), $this->transactional(), $this->eventBus)
                ->handle(new RecordImageViewCommand(GalleryIds::IMAGE));
            self::fail('An image deleted meanwhile should not be counted.');
        } catch (ImageNotFoundException) {
            $this->assertSame([], $this->eventBus->published);
        }
    }

    public function testAnInvalidIdentifierIsRejected(): void
    {
        $this->expectException(InvalidUuidException::class);

        $this->handler()->handle(new RecordImageViewCommand('not-a-uuid'));
    }

    private function handler(): RecordImageViewCommandHandler
    {
        return new RecordImageViewCommandHandler($this->images, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
