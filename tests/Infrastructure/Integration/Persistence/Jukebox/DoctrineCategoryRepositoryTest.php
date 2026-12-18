<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Jukebox;

use App\Domain\Jukebox\Exception\CategoryNotEmptyException;
use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryDescription;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\Tree\TreeNode;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Persistence\Doctrine\Jukebox\DoctrineCategoryRepository;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCategoryRepositoryTest extends KernelTestCase
{
    use JukeboxRepositoryTestTrait;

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
        $this->categories->add($this->category(self::ROCK, 'Rock', null, 'Toutes les guitares.'));
        $this->categories->add($this->category(self::METAL, 'Metal', self::ROCK));

        $this->em->clear();

        $metal = $this->categories->findById(CategoryId::fromString(self::METAL));

        $this->assertInstanceOf(Category::class, $metal);
        $this->assertSame('Metal', $metal->getTitle()->toString());
        $this->assertSame('metal', $metal->getSlug()->toString());
        $this->assertSame(self::ROCK, $metal->getParentId()?->toString());
        $this->assertNull($metal->getDescription());
        $this->assertSame(0, $metal->getSongCount());
        $this->assertSame('Toutes les guitares.', $this->categories->findById(CategoryId::fromString(self::ROCK))?->getDescription()?->toString());
        $this->assertNull($this->categories->findById(CategoryId::fromString(self::JAZZ)));
    }

    public function testFindAllReturnsTheWholeTreeSortedByTitleWithoutExtraQueries(): void
    {
        $this->seedTree();

        $all = $this->categories->findAll();

        $this->assertSame(['Heavy', 'Jazz', 'Metal', 'Nwobhm', 'Rock'], array_map(static fn (Category $category): string => $category->getTitle()->toString(), $all));

        $tree = Tree::fromNodes(array_map(
            static fn (Category $category): TreeNode => new TreeNode($category->getId()->toString(), $category->getParentId()?->toString()),
            $all,
        ));
        $this->assertSame([self::HEAVY, self::METAL, self::ROCK], $tree->ancestorsOf(self::NWOBHM));
    }

    public function testSaveMovesRetitlesAndDescribes(): void
    {
        $this->seedTree();
        $heavy = $this->categories->findById(CategoryId::fromString(self::HEAVY));
        $this->assertInstanceOf(Category::class, $heavy);
        $now = new DateTimeImmutable('2026-12-19 10:00:00');

        $heavy->retitle(CategoryTitle::fromString('Heavy metal'), Slug::fromString('heavy-metal'), $now);
        $heavy->describe(CategoryDescription::fromString('Années 80.'), $now);
        $heavy->moveUnder(CategoryId::fromString(self::JAZZ), $this->tree(), $now);

        $this->categories->save($heavy);
        $this->em->clear();

        $saved = $this->categories->findById(CategoryId::fromString(self::HEAVY));
        $this->assertInstanceOf(Category::class, $saved);
        $this->assertSame('Heavy metal', $saved->getTitle()->toString());
        $this->assertSame('Années 80.', $saved->getDescription()?->toString());
        $this->assertSame(self::JAZZ, $saved->getParentId()?->toString());
        $this->assertEquals($now, $saved->getUpdatedAt());

        $saved->moveUnder(null, $this->tree(), $now);
        $saved->describe(null, $now);

        $this->categories->save($saved);
        $this->em->clear();

        $this->assertNull($this->categories->findById(CategoryId::fromString(self::HEAVY))?->getParentId());
        $this->assertNull($this->categories->findById(CategoryId::fromString(self::HEAVY))?->getDescription());
    }

    /**
     * Le compteur a bougé (un morceau déposé) depuis la lecture de la catégorie : la sauvegarde de
     * cette lecture ne le ramène pas en arrière.
     */
    public function testSaveNeverOverwritesTheSongCount(): void
    {
        $this->seedTree();
        $heavy = $this->categories->findById(CategoryId::fromString(self::HEAVY));
        $this->assertInstanceOf(Category::class, $heavy);
        $this->em->getConnection()->executeStatement('UPDATE jukebox_category SET song_count = 5 WHERE id = :id', ['id' => self::HEAVY]);

        $heavy->retitle(CategoryTitle::fromString('Heavy metal'), Slug::fromString('heavy-metal'), new DateTimeImmutable());
        $this->categories->save($heavy);

        $this->assertSame(5, $this->songCount(self::HEAVY));
    }

    public function testSaveOfAnUnknownCategoryIsRefused(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->categories->save($this->category(self::JAZZ, 'Jazz', null));
    }

    public function testDeleteRemovesAnEmptyCategory(): void
    {
        $this->seedTree();

        $jazz = $this->categories->findById(CategoryId::fromString(self::JAZZ));
        $this->assertInstanceOf(Category::class, $jazz);
        $this->categories->delete($jazz);
        $this->categories->delete($jazz);

        $this->em->clear();

        $this->assertNull($this->categories->findById(CategoryId::fromString(self::JAZZ)));
    }

    /**
     * Sans passer par l'agrégat : la clé étrangère seule refuse, et le refus devient le même 409.
     */
    public function testTheDatabaseRefusesToDeleteACategoryThatStillHasChildren(): void
    {
        $this->seedTree();
        $metal = $this->categories->findById(CategoryId::fromString(self::METAL));
        $this->assertInstanceOf(Category::class, $metal);

        $this->expectException(CategoryNotEmptyException::class);
        $this->expectExceptionMessage('This category is no longer empty. Move or delete its content first.');

        $this->categories->delete($metal);
    }

    public function testIsTitleOrSlugTaken(): void
    {
        $this->seedTree();

        $this->assertTrue($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Rock'), Slug::fromString('autre')));
        $this->assertTrue($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Autre'), Slug::fromString('rock')));
        $this->assertFalse($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Rock'), Slug::fromString('rock'), CategoryId::fromString(self::ROCK)));
        $this->assertFalse($this->categories->isTitleOrSlugTaken(CategoryTitle::fromString('Music'), Slug::fromString('music')));
    }

    public function testTheUniqueConstraintAnswersTheSameConflict(): void
    {
        $this->categories->add($this->category(self::ROCK, 'Rock', null));

        $this->expectException(CategoryTitleAlreadyUsedException::class);

        $this->categories->add($this->category(self::JAZZ, 'Rock', null));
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
    public function testTheSongCountCannotGoBelowZero(): void
    {
        $this->seedTree();

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/jukebox_category_song_count_check/');

        $this->em->getConnection()->executeStatement('UPDATE jukebox_category SET song_count = song_count - 1 WHERE id = :id', ['id' => self::ROCK]);
    }

    private function tree(): Tree
    {
        return Tree::fromNodes(array_map(
            static fn (Category $category): TreeNode => new TreeNode($category->getId()->toString(), $category->getParentId()?->toString()),
            $this->categories->findAll(),
        ));
    }
}
