<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Gallery;

use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\ImageNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageFile;
use App\Domain\Gallery\ValueObject\ImageId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineImageRepositoryTest extends KernelTestCase
{
    use GalleryRepositoryTestTrait;

    private const string IMAGE_ID = '77777777-7777-4777-8777-777777777777';

    private const string UNKNOWN = '88888888-8888-4888-8888-888888888888';

    protected function setUp(): void
    {
        $this->bootRepositories();
        $this->seedTree();
    }

    public function testAddedImageIsReadBackAndCounted(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $this->em->clear();

        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));

        $this->assertInstanceOf(Image::class, $image);
        $this->assertSame(self::OIL, $image->getCategoryId()->toString());
        $this->assertTrue($image->getFile()->equals(ImageFile::of('abc.jpg', 1280, 960, 204800)));
        $this->assertSame(0, $image->getViewCount());
        $this->assertSame(1, $this->imageCount(self::OIL));
        $this->assertNull($this->images->findById(ImageId::fromString(self::UNKNOWN)));
        $this->assertImageCountsMatchTheImages();
    }

    public function testAnImageInADeletedCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->images->add($this->image(self::UNKNOWN));
    }

    public function testMovingAnImageMovesOneUnitBetweenTheCounters(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);

        $image->moveTo(CategoryId::fromString(self::NATURE), new DateTimeImmutable());
        $this->images->save($image);

        $this->assertSame(0, $this->imageCount(self::OIL));
        $this->assertSame(1, $this->imageCount(self::NATURE));
        $this->assertImageCountsMatchTheImages();
    }

    /**
     * Deux images échangés entre deux catégories s'interbloqueraient si chaque déplacement corrigeait
     * d'abord la catégorie qu'il quitte : l'ordre est donc le même dans les deux sens. `cmin` est le
     * rang, dans la transaction, de la commande qui a écrit la ligne.
     */
    #[DataProvider('provideMoves')]
    public function testTheCountersAreCorrectedInTheSameOrderBothWays(string $from, string $to): void
    {
        $this->images->add($this->image($from, id: self::IMAGE_ID));
        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);

        $image->moveTo(CategoryId::fromString($to), new DateTimeImmutable());
        $this->images->save($image);

        $expected = [$from, $to];
        sort($expected);

        $this->assertSame($expected, $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM gallery_category WHERE id IN (:from, :to) ORDER BY cmin::text::bigint',
            ['from' => $from, 'to' => $to],
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMoves(): iterable
    {
        yield 'one way' => [self::ART, self::NATURE];
        yield 'the other way' => [self::NATURE, self::ART];
    }

    public function testSavingWithoutMovingLeavesTheCountersAlone(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);

        $image->replaceFile(ImageFile::of('def.png', 640, 480, 1024), new DateTimeImmutable());
        $this->images->save($image);
        $this->em->clear();

        $this->assertSame('def.png', $this->images->findById(ImageId::fromString(self::IMAGE_ID))?->getFile()->getName());
        $this->assertSame(1, $this->imageCount(self::OIL));
        $this->assertImageCountsMatchTheImages();
    }

    /**
     * Un autre déplacement a eu lieu entre la lecture de l'image et sa sauvegarde : le compteur
     * corrigé est celui de la catégorie où l'image se trouve **en base**, pas celle de la lecture.
     */
    public function testAConcurrentMoveIsTakenFromTheDatabase(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);
        $this->em->clear();

        $concurrent = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $concurrent);
        $concurrent->moveTo(CategoryId::fromString(self::ART), new DateTimeImmutable());
        $this->images->save($concurrent);
        $this->em->clear();

        $image->moveTo(CategoryId::fromString(self::NATURE), new DateTimeImmutable());
        $this->images->save($image);

        $this->assertSame(0, $this->imageCount(self::OIL));
        $this->assertSame(0, $this->imageCount(self::ART));
        $this->assertSame(1, $this->imageCount(self::NATURE));
        $this->assertImageCountsMatchTheImages();
    }

    public function testSavingAnUnknownImageIsRefused(): void
    {
        $this->expectException(ImageNotFoundException::class);

        $this->images->save($this->image(self::OIL, id: self::UNKNOWN));
    }

    public function testMovingIntoADeletedCategoryIsRefused(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);
        $image->moveTo(CategoryId::fromString(self::UNKNOWN), new DateTimeImmutable());

        $this->expectException(CategoryNotFoundException::class);

        $this->images->save($image);
    }

    public function testDeleteRemovesTheImageAndUncountsIt(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $this->images->add($this->image(self::OIL));

        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);

        $this->images->delete($image);
        $this->images->delete($image);

        $this->em->clear();

        $this->assertNull($this->images->findById(ImageId::fromString(self::IMAGE_ID)));
        $this->assertSame(1, $this->imageCount(self::OIL));
        $this->assertImageCountsMatchTheImages();
    }

    public function testListFiltersOnTheCategoryOrOnItsWholeBranch(): void
    {
        $this->images->add($this->image(self::ART, 'art.jpg'));
        $this->images->add($this->image(self::OIL, 'oil.jpg'));
        $this->images->add($this->image(self::PORTRAIT, 'portrait.jpg'));
        $this->images->add($this->image(self::NATURE, 'nature.jpg'));

        $this->em->clear();
        $order = ['imageName' => 'ASC'];

        $all = $this->images->list(null, false, $order, 1, 30);
        $direct = $this->images->list(CategoryId::fromString(self::PAINTING), false, $order, 1, 30);
        $branch = $this->images->list(CategoryId::fromString(self::PAINTING), true, $order, 1, 30);
        $deep = $this->images->list(CategoryId::fromString(self::ART), true, $order, 1, 30);

        $this->assertSame(['art.jpg', 'nature.jpg', 'oil.jpg', 'portrait.jpg'], $this->names($all['items']));
        $this->assertSame(4, $all['totalItems']);
        $this->assertSame([], $direct['items']);
        $this->assertSame(['oil.jpg', 'portrait.jpg'], $this->names($branch['items']));
        $this->assertSame(['art.jpg', 'oil.jpg', 'portrait.jpg'], $this->names($deep['items']));
        $this->assertSame(3, $deep['totalItems']);
    }

    public function testListSortsAndPaginates(): void
    {
        $this->images->add($this->image(self::OIL, 'b.jpg'));
        $this->images->add($this->image(self::ART, 'a.jpg'));
        $this->images->add($this->image(self::NATURE, 'c.jpg'));

        $this->em->clear();

        $byCategory = $this->images->list(null, false, ['category.title' => 'DESC', 'unknown' => 'ASC'], 1, 30);
        $secondPage = $this->images->list(null, false, ['imageName' => 'DESC'], 2, 2);

        $this->assertSame(['b.jpg', 'c.jpg', 'a.jpg'], $this->names($byCategory['items']));
        $this->assertSame(['a.jpg'], $this->names($secondPage['items']));
        $this->assertSame(3, $secondPage['totalItems']);
        $this->assertSame(2, $secondPage['totalPages']);
        $this->assertSame(1, $this->images->list(null, false, [], 1, 0)['totalPages']);
    }

    /**
     * Les vues s'ajoutent en base ; une sauvegarde d'une image lue avant ne les efface pas.
     */
    public function testViewsAreCountedInTheDatabaseOnly(): void
    {
        $this->images->add($this->image(self::OIL, id: self::IMAGE_ID));
        $image = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $image);

        $this->assertTrue($this->images->incrementViewCount(ImageId::fromString(self::IMAGE_ID)));
        $this->assertTrue($this->images->incrementViewCount(ImageId::fromString(self::IMAGE_ID)));
        $this->assertFalse($this->images->incrementViewCount(ImageId::fromString(self::UNKNOWN)));
        $image->replaceFile(ImageFile::of('def.png', 640, 480, 1024), new DateTimeImmutable());
        $this->images->save($image);
        $this->em->clear();

        $saved = $this->images->findById(ImageId::fromString(self::IMAGE_ID));
        $this->assertInstanceOf(Image::class, $saved);
        $this->assertSame(2, $saved->getViewCount());
        $this->assertSame('def.png', $saved->getFile()->getName());
    }

    /**
     * @param list<Image> $images
     *
     * @return list<string>
     */
    private function names(array $images): array
    {
        return array_map(static fn (Image $image): string => $image->getFile()->getName(), $images);
    }
}
