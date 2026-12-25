<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Gallery;

use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\SlugGeneratorInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Tests\Application\Unit\Gallery\Double\InMemoryCategoryRepository;
use App\Tests\Application\Unit\Gallery\Double\InMemoryImageRepository;
use App\Tests\Application\Unit\Gallery\Double\RecordingEventBus;
use DateTimeImmutable;

/**
 * Un arbre de quatre catégories et ses doubles :
 *
 * ```text
 * Art (ART, 1 image)
 * └── Painting (PAINTING, 2 images)
 *     └── Oil (OIL, 4 images)
 * Nature (NATURE, 0 image)
 * ```
 */
trait GalleryTestTrait
{
    private InMemoryCategoryRepository $categories;

    private InMemoryImageRepository $images;

    private RecordingEventBus $eventBus;

    private function setUpGallery(): void
    {
        $this->categories = new InMemoryCategoryRepository();
        $this->images = new InMemoryImageRepository();
        $this->eventBus = new RecordingEventBus();

        $this->categories->add($this->category(GalleryIds::ART, 'Art', null, 1));
        $this->categories->add($this->category(GalleryIds::PAINTING, 'Painting', GalleryIds::ART, 2));
        $this->categories->add($this->category(GalleryIds::OIL, 'Oil', GalleryIds::PAINTING, 4));
        $this->categories->add($this->category(GalleryIds::NATURE, 'Nature', null, 0));
    }

    private function category(string $id, string $title, ?string $parentId, int $imageCount, ?string $description = null): Category
    {
        return Category::reconstitute(
            id: CategoryId::fromString($id),
            title: CategoryTitle::fromString($title),
            slug: Slug::fromString(strtolower($title)),
            description: null === $description ? null : CategoryDescription::fromString($description),
            parentId: null === $parentId ? null : CategoryId::fromString($parentId),
            imageCount: $imageCount,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    private function storeImage(?string $ownerId = GalleryIds::MODERATOR, string $categoryId = GalleryIds::OIL): Image
    {
        $image = Image::reconstitute(
            id: ImageId::fromString(GalleryIds::IMAGE),
            categoryId: CategoryId::fromString($categoryId),
            ownerId: null === $ownerId ? null : ImageOwnerId::fromString($ownerId),
            file: ImageFile::of('old.jpg', 1280, 960, 204800),
            viewCount: 7,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
        $this->images->add($image);

        return $image;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-02-01 10:00:00');
    }

    private function clock(): ClockInterface
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($this->now());

        return $clock;
    }

    private function transactional(): TransactionalInterface
    {
        $transactional = $this->createStub(TransactionalInterface::class);
        $transactional->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());

        return $transactional;
    }

    private function slugGenerator(): SlugGeneratorInterface
    {
        $slugGenerator = $this->createStub(SlugGeneratorInterface::class);
        $slugGenerator->method('generate')->willReturnCallback(
            static fn (string $value): Slug => Slug::fromString(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-')),
        );

        return $slugGenerator;
    }
}
