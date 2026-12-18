<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Gallery;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;

/**
 * ```text
 * Art (1 image)
 * └── Painting
 *     └── Oil (2 images)
 * Nature
 * ```.
 *
 * Toutes les images ont été déposées par le même modérateur, et passent par le repository : les
 * compteurs de catégories sont donc ceux qu'une vraie série de dépôts aurait laissés.
 */
final readonly class GalleryTestDataSeeder
{
    public const string ART = '1a2b3c4d-0001-4a00-8000-000000000001';

    public const string PAINTING = '1a2b3c4d-0002-4a00-8000-000000000002';

    public const string OIL = '1a2b3c4d-0003-4a00-8000-000000000003';

    public const string NATURE = '1a2b3c4d-0004-4a00-8000-000000000004';

    public const string ART_IMAGE = '2a2b3c4d-0001-4a00-8000-000000000001';

    public const string OIL_IMAGE = '2a2b3c4d-0002-4a00-8000-000000000002';

    public const string OIL_IMAGE_NAME = '0123456789abcdef0123456789abcdef.jpg';

    public function __construct(
        private CategoryRepositoryInterface $categories,
        private ImageRepositoryInterface $images,
        private TransactionalInterface $transactional,
    ) {
    }

    public function seed(string $moderatorId): void
    {
        $this->transactional->transactional(function () use ($moderatorId): void {
            $this->categories->add($this->category(self::ART, 'Art', null));
            $this->categories->add($this->category(self::PAINTING, 'Painting', self::ART));
            $this->categories->add($this->category(self::OIL, 'Oil', self::PAINTING));
            $this->categories->add($this->category(self::NATURE, 'Nature', null));

            $this->images->add($this->image(self::ART_IMAGE, self::ART, $moderatorId, 'fedcba9876543210fedcba9876543210.jpg', '2026-01-01'));
            $this->images->add($this->image(self::OIL_IMAGE, self::OIL, $moderatorId, self::OIL_IMAGE_NAME, '2026-01-02'));
            $this->images->add($this->image('2a2b3c4d-0003-4a00-8000-000000000003', self::OIL, $moderatorId, 'aaaabbbbccccddddeeeeffff00001111.png', '2026-01-03'));
        });
    }

    private function category(string $id, string $title, ?string $parentId): Category
    {
        return Category::create(
            id: CategoryId::fromString($id),
            title: CategoryTitle::fromString($title),
            slug: Slug::fromString(strtolower($title)),
            description: null,
            parentId: null === $parentId ? null : CategoryId::fromString($parentId),
            now: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    private function image(string $id, string $categoryId, string $ownerId, string $name, string $date): Image
    {
        return Image::upload(
            id: ImageId::fromString($id),
            categoryId: CategoryId::fromString($categoryId),
            ownerId: ImageOwnerId::fromString($ownerId),
            file: ImageFile::of($name, 1280, 960, 204800),
            now: new DateTimeImmutable($date . ' 10:00:00'),
        );
    }
}
