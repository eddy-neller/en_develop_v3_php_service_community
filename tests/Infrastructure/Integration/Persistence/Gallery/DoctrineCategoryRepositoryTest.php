<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Gallery;

use App\Domain\Gallery\Exception\CategoryNotEmptyException;
use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Gallery\Model\Category;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\Tree\TreeNode;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Persistence\Doctrine\Gallery\DoctrineCategoryRepository;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCategoryRepositoryTest extends KernelTestCase
{
    use GalleryRepositoryTestTrait;

    protected function setUp(): void
    {
        $this->bootRepositories();
    }

    public function testNextIdentityDrawsADifferentIdentifierEachTime(): void
    {
        $this->assertFalse($this->categories->nextIdentity()->equals($this->categories->nextIdentity()));
    }

    public function testAddedCategoryIsReadBack(): void
    {
        $this->categories->add($this->category(self::ART, 'Art', null, 'Les arts.'));
        $this->categories->add($this->category(self::PAINTING, 'Painting', self::ART));

        $this->em->clear();

        $painting = $this->categories->findById(CategoryId::fromString(self::PAINTING));

        $this->assertInstanceOf(Category::class, $painting);
        $this->assertSame('Painting', $painting->getTitle()->toString());
        $this->assertSame('painting', $painting->getSlug()->toString());
        $this->assertSame(self::ART, $painting->getParentId()?->toString());
        $this->assertNull($painting->getDescription());
        $this->assertSame(0, $painting->getImageCount());
        $this->assertSame('Les arts.', $this->categories->findById(CategoryId::fromString(self::ART))?->getDescription()?->toString());
        $this->assertNull($this->categories->findById(CategoryId::fromString(self::NATURE)));
    }

    public function testFindAllReturnsTheWholeTreeSortedByTitleWithoutExtraQueries(): void
    {
        $this->seedTree();

        $all = $this->categories->findAll();

        $this->assertSame(['Art', 'Nature', 'Oil', 'Painting', 'Portrait'], array_map(static fn (Category $category): string => $category->getTitle()->toString(), $all));

        $tree = Tree::fromNodes(array_map(
            static fn (Category $category): TreeNode => new TreeNode($category->getId()->toString(), $category->getParentId()?->toString()),
            $all,
        ));
        $this->assertSame([self::OIL, self::PAINTING, self::ART], $tree->ancestorsOf(self::PORTRAIT));
    }

    public function testSaveMovesRetitlesAndDescribes(): void
    {
        $this->seedTree();
        $oil = $this->categories->findById(CategoryId::fromString(self::OIL));
        $this->assertInstanceOf(Category::class, $oil);
        $now = new DateTimeImmutable('2026-12-19 10:00:00');

        $oil->retitle(CategoryTitle::fromString('Oil painting'), Slug::fromString('oil-painting'), $now);
        $oil->describe(CategoryDescription::fromString("À l'huile."), $now);
        $oil->moveUnder(CategoryId::fromString(self::NATURE), $this->tree(), $now);

        $this->categories->save($oil);
        $this->em->clear();

        $saved = $this->categories->findById(CategoryId::fromString(self::OIL));
        $this->assertInstanceOf(Category::class, $saved);
        $this->assertSame('Oil painting', $saved->getTitle()->toString());
        $this->assertSame("À l'huile.", $saved->getDescription()?->toString());
        $this->assertSame(self::NATURE, $saved->getParentId()?->toString());
        $this->assertEquals($now, $saved->getUpdatedAt());

        $saved->moveUnder(null, $this->tree(), $now);
        $saved->describe(null, $now);

        $this->categories->save($saved);
        $this->em->clear();

        $this->assertNull($this->categories->findById(CategoryId::fromString(self::OIL))?->getParentId());
        $this->assertNull($this->categories->findById(CategoryId::fromString(self::OIL))?->getDescription());
    }

    /**
     * Le compteur a bougé (une image déposée) depuis la lecture de la catégorie : la sauvegarde de
     * cette lecture ne le ramène pas en arrière.
     */
    public function testSaveNeverOverwritesTheImageCount(): void
    {
        $this->seedTree();
        $oil = $this->categories->findById(CategoryId::fromString(self::OIL));
        $this->assertInstanceOf(Category::class, $oil);
        $this->em->getConnection()->executeStatement('UPDATE gallery_category SET image_count = 5 WHERE id = :id', ['id' => self::OIL]);

        $oil->retitle(CategoryTitle::fromString('Oil painting'), Slug::fromString('oil-painting'), new DateTimeImmutable());
        $this->categories->save($oil);

        $this->assertSame(5, $this->imageCount(self::OIL));
    }

    public function testSaveOfAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->categories->save($this->category(self::NATURE, 'Nature', null));
    }

    public function testDeleteRemovesAnEmptyCategory(): void
    {
        $this->seedTree();

        $nature = $this->categories->findById(CategoryId::fromString(self::NATURE));
        $this->assertInstanceOf(Category::class, $nature);
        $this->categories->delete($nature);
        $this->categories->delete($nature);

        $this->em->clear();

        $this->assertNull($this->categories->findById(CategoryId::fromString(self::NATURE)));
    }

    /**
     * Sans passer par l'agrégat : la clé étrangère seule refuse, et le refus devient le même 409.
     */
    public function testTheDatabaseRefusesToDeleteACategoryThatStillHasChildren(): void
    {
        $this->seedTree();
        $painting = $this->categories->findById(CategoryId::fromString(self::PAINTING));
        $this->assertInstanceOf(Category::class, $painting);

        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('This category is no longer empty. Move or delete its content first.');

        $this->categories->delete($painting);
    }

    public function testIsTitleOrSlugTaken(): void
    {
        $this->seedTree();

        $this->assertTrue($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Art'), Slug::fromString('autre')));
        $this->assertTrue($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Autre'), Slug::fromString('art')));
        $this->assertFalse($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Art'), Slug::fromString('art'), CategoryId::fromString(self::ART)));
        $this->assertFalse($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Music'), Slug::fromString('music')));
    }

    public function testTheUniqueConstraintAnswersTheSameConflict(): void
    {
        $this->categories->add($this->category(self::ART, 'Art', null));

        $this->expectException(CategoryTitleAlreadyUsedException::class);

        $this->categories->add($this->category(self::NATURE, 'Art', null));
    }

    /**
     * Le verrou tient jusqu'à la fin de la transaction : une autre connexion ne peut pas le prendre.
     * Le test tourne dans la transaction que DAMA ouvre pour lui.
     */
    public function testLockTreeHoldsTheTreeUntilTheTransactionEnds(): void
    {
        $other = DriverManager::getConnection($this->em->getConnection()->getParams());
        $tryLock = 'SELECT pg_try_advisory_xact_lock(hashtext(:lock))';

        try {
            $this->categories->lockTree();

            $this->assertFalse((bool) $other->fetchOne($tryLock, ['lock' => DoctrineCategoryRepository::TREE_LOCK]));
        } finally {
            $other->close();
        }
    }

    /**
     * Le compteur ne descend jamais sous zéro : un décrément en trop est une erreur, pas une dérive.
     */
    public function testTheImageCountCannotGoBelowZero(): void
    {
        $this->seedTree();

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/gallery_category_image_count_check/');

        $this->em->getConnection()->executeStatement('UPDATE gallery_category SET image_count = image_count - 1 WHERE id = :id', ['id' => self::ART]);
    }

    private function tree(): Tree
    {
        return Tree::fromNodes(array_map(
            static fn (Category $category): TreeNode => new TreeNode($category->getId()->toString(), $category->getParentId()?->toString()),
            $this->categories->findAll(),
        ));
    }
}
