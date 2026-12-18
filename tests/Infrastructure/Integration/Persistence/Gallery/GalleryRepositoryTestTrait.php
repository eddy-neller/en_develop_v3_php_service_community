<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Gallery;

use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\Gallery\ValueObject\ImageOwnerId;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Adapter\Uuid\RamseyUuidGenerator;
use App\Infrastructure\Persistence\Doctrine\Gallery\CategoryMapper;
use App\Infrastructure\Persistence\Doctrine\Gallery\DoctrineCategoryRepository;
use App\Infrastructure\Persistence\Doctrine\Gallery\DoctrineImageRepository;
use App\Infrastructure\Persistence\Doctrine\Gallery\ImageMapper;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Un arbre de quatre niveaux, partagé par les deux tests :
 *
 * ```text
 * art (ART)
 * └── painting (PAINTING)
 *     └── oil (OIL)
 *         └── portrait (PORTRAIT)
 * nature (NATURE)
 * ```
 */
trait GalleryRepositoryTestTrait
{
    private const string ART = '11111111-1111-4111-8111-111111111111';

    private const string PAINTING = '22222222-2222-4222-8222-222222222222';

    private const string OIL = '33333333-3333-4333-8333-333333333333';

    private const string PORTRAIT = '44444444-4444-4444-8444-444444444444';

    private const string NATURE = '55555555-5555-4555-8555-555555555555';

    private const string OWNER = '66666666-6666-4666-8666-666666666666';

    private EntityManagerInterface $em;

    private DoctrineCategoryRepository $categories;

    private DoctrineImageRepository $images;

    private function bootRepositories(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->categories = new DoctrineCategoryRepository($em, new CategoryMapper($em), new RamseyUuidGenerator());
        $this->images = new DoctrineImageRepository($em, new ImageMapper($em), new RamseyUuidGenerator());
    }

    private function seedTree(): void
    {
        $this->categories->add($this->category(self::ART, 'Art', null));
        $this->categories->add($this->category(self::PAINTING, 'Painting', self::ART));
        $this->categories->add($this->category(self::OIL, 'Oil', self::PAINTING));
        $this->categories->add($this->category(self::PORTRAIT, 'Portrait', self::OIL));
        $this->categories->add($this->category(self::NATURE, 'Nature', null));

        $this->em->clear();
    }

    private function category(string $id, string $title, ?string $parentId, ?string $description = null): Category
    {
        return Category::create(
            id: CategoryId::fromString($id),
            title: CategoryTitle::fromString($title),
            slug: Slug::fromString(strtolower($title)),
            description: null === $description ? null : CategoryDescription::fromString($description),
            parentId: null === $parentId ? null : CategoryId::fromString($parentId),
            now: new DateTimeImmutable('2026-12-18 10:00:00'),
        );
    }

    private function image(string $categoryId, string $name = 'abc.jpg', ?string $id = null): Image
    {
        return Image::upload(
            id: null === $id ? $this->images->nextIdentity() : ImageId::fromString($id),
            categoryId: CategoryId::fromString($categoryId),
            ownerId: ImageOwnerId::fromString(self::OWNER),
            file: ImageFile::of($name, 1280, 960, 204800),
            now: new DateTimeImmutable('2026-12-18 10:00:00'),
        );
    }

    private function imageCount(string $categoryId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT image_count FROM gallery_category WHERE id = :id', ['id' => $categoryId]);
    }

    /**
     * L'invariant du compteur stocké : il vaut toujours le vrai nombre d'images de la catégorie.
     */
    private function assertImageCountsMatchTheImages(): void
    {
        $drifts = $this->em->getConnection()->fetchAllAssociative(
            'SELECT c.id, c.image_count, COUNT(i.id) AS real_count FROM gallery_category c'
            . ' LEFT JOIN gallery_image i ON i.category_id = c.id GROUP BY c.id, c.image_count'
            . ' HAVING c.image_count <> COUNT(i.id)',
        );

        self::assertSame([], $drifts, 'image_count drifted from the real number of images');
    }
}
