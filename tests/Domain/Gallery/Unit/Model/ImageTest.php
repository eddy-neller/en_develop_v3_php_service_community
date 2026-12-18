<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\Model;

use App\Domain\Gallery\Event\ImageDeletedEvent;
use App\Domain\Gallery\Event\ImageFileReplacedEvent;
use App\Domain\Gallery\Event\ImageMovedEvent;
use App\Domain\Gallery\Event\ImageOwnerForgottenEvent;
use App\Domain\Gallery\Event\ImageUploadedEvent;
use App\Domain\Gallery\Event\ImageViewedEvent;
use App\Domain\Gallery\Exception\GalleryImageEditDeniedException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageTest extends TestCase
{
    private const string IMAGE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440001';

    private const string OTHER_CATEGORY_ID = '550e8400-e29b-41d4-a716-446655440002';

    private const string OWNER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string OTHER_ID = '550e8400-e29b-41d4-a716-446655440022';

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->createdAt = new DateTimeImmutable('2026-01-01 10:00:00');
        $this->now = new DateTimeImmutable('2026-12-18 10:00:00');
    }

    public function testUploadStartsWithoutViews(): void
    {
        $image = Image::upload(
            id: ImageId::fromString(self::IMAGE_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            ownerId: ImageOwnerId::fromString(self::OWNER_ID),
            file: ImageFile::of('abc.jpg', 1280, 960, 204800),
            now: $this->now,
        );

        $this->assertSame(self::IMAGE_ID, $image->getId()->toString());
        $this->assertSame(self::CATEGORY_ID, $image->getCategoryId()->toString());
        $this->assertSame(self::OWNER_ID, $image->getOwnerId()?->toString());
        $this->assertSame('abc.jpg', $image->getFile()->getName());
        $this->assertSame(0, $image->getViewCount());
        $this->assertSame($this->now, $image->getCreatedAt());
        $this->assertSame($this->now, $image->getUpdatedAt());
        $this->assertInstanceOf(ImageUploadedEvent::class, $image->releaseEvents()[0]);
    }

    public function testReconstituteRecordsNothing(): void
    {
        $image = $this->image();

        $this->assertSame(42, $image->getViewCount());
        $this->assertSame($this->createdAt, $image->getCreatedAt());
        $this->assertSame([], $image->getDomainEvents());
    }

    public function testReconstituteRefusesNegativeViews(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('An image cannot have -1 views.');

        Image::reconstitute(
            ImageId::fromString(self::IMAGE_ID),
            CategoryId::fromString(self::CATEGORY_ID),
            null,
            ImageFile::of('abc.jpg', 1, 1, 1),
            -1,
            $this->createdAt,
            $this->createdAt,
        );
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function allowedEditors(): iterable
    {
        yield 'administrator' => [self::OTHER_ID, true];
        yield 'administrator without account' => [null, true];
        yield 'its owner' => [self::OWNER_ID, false];
    }

    #[DataProvider('allowedEditors')]
    public function testAssertEditableByLetsTheAdministratorAndTheOwnerThrough(?string $editor, bool $isAdministrator): void
    {
        $this->image()->assertEditableBy(null === $editor ? null : ImageOwnerId::fromString($editor), $isAdministrator);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function refusedEditors(): iterable
    {
        yield 'another moderator' => [self::OTHER_ID, self::OWNER_ID];
        yield 'nobody' => [null, self::OWNER_ID];
        yield 'anyone, once the owner is gone' => [self::OWNER_ID, null];
    }

    #[DataProvider('refusedEditors')]
    public function testAssertEditableByRefusesTheOthers(?string $editor, ?string $owner): void
    {
        $this->expectException(GalleryImageEditDeniedException::class);
        $this->expectExceptionMessage('Only the administrator or the moderator who uploaded this image can change it.');

        $this->image($owner)->assertEditableBy(null === $editor ? null : ImageOwnerId::fromString($editor), false);
    }

    public function testMoveToAnotherCategory(): void
    {
        $image = $this->image();

        $image->moveTo(CategoryId::fromString(self::OTHER_CATEGORY_ID), $this->now);

        $this->assertSame(self::OTHER_CATEGORY_ID, $image->getCategoryId()->toString());
        $this->assertSame($this->now, $image->getUpdatedAt());
        $event = $image->releaseEvents()[0];
        $this->assertInstanceOf(ImageMovedEvent::class, $event);
        $this->assertSame(self::CATEGORY_ID, $event->getPreviousCategoryId()->toString());
        $this->assertSame(self::OTHER_CATEGORY_ID, $event->getCategoryId()->toString());
    }

    public function testMoveToTheSameCategoryRecordsNothing(): void
    {
        $image = $this->image();

        $image->moveTo(CategoryId::fromString(self::CATEGORY_ID), $this->now);

        $this->assertSame($this->createdAt, $image->getUpdatedAt());
        $this->assertSame([], $image->releaseEvents());
    }

    public function testReplaceFile(): void
    {
        $image = $this->image();

        $image->replaceFile(ImageFile::of('def.png', 640, 480, 1024), $this->now);

        $this->assertSame('def.png', $image->getFile()->getName());
        $this->assertSame($this->now, $image->getUpdatedAt());
        $this->assertInstanceOf(ImageFileReplacedEvent::class, $image->releaseEvents()[0]);
    }

    public function testForgetOwnerOnlyOnce(): void
    {
        $image = $this->image();

        $image->forgetOwner($this->now);
        $image->forgetOwner($this->now);

        $this->assertNull($image->getOwnerId());
        $events = $image->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ImageOwnerForgottenEvent::class, $events[0]);
    }

    public function testRecordViewRecordsTheFactWithoutRevisingTheImage(): void
    {
        $image = $this->image();

        $image->recordView($this->now);

        $events = $image->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(ImageViewedEvent::class, $events[0]);
        $this->assertSame($this->now, $events[0]->occurredOn());
        $this->assertSame(42, $image->getViewCount(), 'Le compteur est écrit par le repository.');
        $this->assertSame($this->createdAt, $image->getUpdatedAt());
    }

    public function testDelete(): void
    {
        $image = $this->image();

        $image->delete($this->now);

        $this->assertInstanceOf(ImageDeletedEvent::class, $image->releaseEvents()[0]);
    }

    private function image(?string $owner = self::OWNER_ID): Image
    {
        return Image::reconstitute(
            id: ImageId::fromString(self::IMAGE_ID),
            categoryId: CategoryId::fromString(self::CATEGORY_ID),
            ownerId: null === $owner ? null : ImageOwnerId::fromString($owner),
            file: ImageFile::of('abc.jpg', 1280, 960, 204800),
            viewCount: 42,
            createdAt: $this->createdAt,
            updatedAt: $this->createdAt,
        );
    }
}
