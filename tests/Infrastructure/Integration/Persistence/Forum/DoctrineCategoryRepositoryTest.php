<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Integration\Persistence\Forum;

use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
use App\Domain\SharedKernel\ValueObject\Slug;
use App\Infrastructure\Persistence\Doctrine\Forum\DoctrineCategoryRepository;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCategoryRepositoryTest extends KernelTestCase
{
    use ForumRepositoryTestTrait;

    private const string NEW_ID = '77777777-7777-4777-8777-777777777777';

    private const string UNKNOWN = '88888888-8888-4888-8888-888888888888';

    protected function setUp(): void
    {
        $this->bootRepositories();
        $this->seedCategories();
    }

    public function testAddedCategoryIsReadBack(): void
    {
        $category = Category::create(
            id: CategoryId::fromString(self::NEW_ID),
            parent: $this->loadCategory(self::MISC),
            name: CategoryName::fromString('Musique'),
            slug: Slug::fromString('musique'),
            description: CategoryDescription::fromString("Ce qui s'écoute."),
            position: CategoryPosition::first(),
            now: new DateTimeImmutable('2026-12-20 12:00:00'),
        );
        $this->categories->add($category);
        $this->em->clear();

        $read = $this->loadCategory(self::NEW_ID);

        $this->assertSame(self::MISC, $read->getParentId()?->toString());
        $this->assertSame('Musique', $read->getName()->toString());
        $this->assertSame('musique', $read->getSlug()->toString());
        $this->assertSame("Ce qui s'écoute.", $read->getDescription()?->toString());
        $this->assertSame(1, $read->getPosition()->toInt());
        $this->assertSame(0, $read->getTopicCount());
        $this->assertNull($this->categories->findById(CategoryId::fromString(self::UNKNOWN)));
    }

    public function testFindAllSortsByRankInEachFamily(): void
    {
        $names = array_map(static fn (Category $category): string => $category->getName()->toString(), $this->categories->findAll());

        $this->assertSame(['Jeux', 'PC', 'Consoles', 'Divers'], $names);
    }

    public function testAddingAtARankPushesTheFollowingSiblings(): void
    {
        $this->categories->add($this->category(self::NEW_ID, 'Annonces', null, 1));

        $this->assertSame(['Annonces' => 1, 'Jeux' => 2, 'Divers' => 3], $this->roots());
    }

    public function testAddingBeyondTheLastRankTakesTheLastPlace(): void
    {
        $this->categories->add($this->category(self::NEW_ID, 'Annonces', null, 9));

        $this->assertSame(['Jeux' => 1, 'Divers' => 2, 'Annonces' => 3], $this->roots());
    }

    public function testRepositioningShiftsTheSiblingsBetween(): void
    {
        $this->categories->add($this->category(self::NEW_ID, 'Annonces', null, 3));
        $category = $this->loadCategory(self::NEW_ID);

        $category->reposition(CategoryPosition::first(), new DateTimeImmutable());

        $this->categories->save($category);

        $this->assertSame(['Annonces' => 1, 'Jeux' => 2, 'Divers' => 3], $this->roots());
    }

    public function testMovingUnderAnotherParentClosesTheGapAndTakesTheLastPlace(): void
    {
        $this->categories->add($this->category(self::NEW_ID, 'Annonces', null, 1));
        $category = $this->loadCategory(self::NEW_ID);

        $category->moveUnder($this->loadCategory(self::GAMES), false, CategoryPosition::fromInt(3), new DateTimeImmutable());

        $this->categories->save($category);
        $this->em->clear();

        $this->assertSame(['Jeux' => 1, 'Divers' => 2], $this->roots());
        $this->assertSame(['PC' => 1, 'Consoles' => 2, 'Annonces' => 3], $this->childrenOf(self::GAMES));
    }

    public function testSavingAWrongRankBringsItBackIntoTheSiblings(): void
    {
        $category = $this->loadCategory(self::GAMES);

        $category->reposition(CategoryPosition::fromInt(9), new DateTimeImmutable());

        $this->categories->save($category);

        $this->assertSame(['Divers' => 1, 'Jeux' => 2], $this->roots());
    }

    public function testRenamingKeepsTheRanks(): void
    {
        $category = $this->loadCategory(self::PC);

        $category->rename(CategoryName::fromString('Ordinateurs'), Slug::fromString('ordinateurs'), new DateTimeImmutable());

        $this->categories->save($category);
        $this->em->clear();

        $this->assertSame(['Ordinateurs' => 1, 'Consoles' => 2], $this->childrenOf(self::GAMES));
    }

    public function testSavingAnUnknownCategoryFails(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->categories->save($this->category(self::UNKNOWN, 'Fantome', null, 1));
    }

    public function testDeletingClosesTheGap(): void
    {
        $this->categories->delete($this->loadCategory(self::PC));
        $this->em->clear();

        $this->assertSame(['Consoles' => 1], $this->childrenOf(self::GAMES));
        $this->assertNull($this->categories->findById(CategoryId::fromString(self::PC)));
    }

    public function testDeletingAnAlreadyDeletedCategoryDoesNothing(): void
    {
        $this->categories->delete($this->category(self::UNKNOWN, 'Fantome', null, 1));

        $this->assertSame(['Jeux' => 1, 'Divers' => 2], $this->roots());
    }

    /**
     * Le contrôle de l'agrégat est passé, mais une sous-catégorie est arrivée entre-temps : la clé
     * étrangère répond le même 409.
     */
    public function testTheForeignKeyRefusesToDeleteAParentThatStillHasChildren(): void
    {
        $this->expectException(CategoryNotEmptyException::class);

        $this->categories->delete($this->loadCategory(self::GAMES));
    }

    public function testASiblingNameIsTakenButNotAnotherFamilysOne(): void
    {
        $games = CategoryId::fromString(self::GAMES);

        $this->assertTrue($this->categories->isNameOrSlugTaken($games, CategoryName::fromString('PC'), Slug::fromString('autre')));
        $this->assertTrue($this->categories->isNameOrSlugTaken($games, CategoryName::fromString('Autre'), Slug::fromString('pc')));
        $this->assertFalse($this->categories->isNameOrSlugTaken($games, CategoryName::fromString('PC'), Slug::fromString('pc'), CategoryId::fromString(self::PC)));
        $this->assertFalse($this->categories->isNameOrSlugTaken(CategoryId::fromString(self::MISC), CategoryName::fromString('PC'), Slug::fromString('pc')));
        $this->assertTrue($this->categories->isNameOrSlugTaken(null, CategoryName::fromString('Divers'), Slug::fromString('autre')));
        $this->assertFalse($this->categories->isNameOrSlugTaken(null, CategoryName::fromString('PC'), Slug::fromString('pc')));
    }

    /**
     * Deux créations simultanées passent chacune le contrôle du cas d'usage : l'index unique, qui
     * couvre aussi les racines (`NULLS NOT DISTINCT`), arrête la seconde par le même 409.
     */
    public function testTheUniqueIndexRefusesTwoRootsWithTheSameName(): void
    {
        $this->expectException(CategoryNameAlreadyUsedException::class);

        $this->categories->add($this->category(self::NEW_ID, 'Divers', null, 3));
    }

    public function testTheLayoutLockIsHeldUntilTheEndOfTheTransaction(): void
    {
        $this->em->getConnection()->transactional(function (): void {
            $this->categories->lockLayout();

            $held = $this->em->getConnection()->fetchOne(
                "SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid() AND objid = hashtext(:lock)::oid",
                ['lock' => DoctrineCategoryRepository::LAYOUT_LOCK],
            );

            $this->assertSame(1, (int) $held);
        });
    }

    public function testNextIdentityGivesAFreshIdentifier(): void
    {
        $this->assertFalse($this->categories->nextIdentity()->equals($this->categories->nextIdentity()));
    }

    /**
     * @return array<string, int>
     */
    private function roots(): array
    {
        return $this->ranks('SELECT name, position FROM forum_category WHERE parent_id IS NULL ORDER BY position', []);
    }

    /**
     * @return array<string, int>
     */
    private function childrenOf(string $parentId): array
    {
        return $this->ranks('SELECT name, position FROM forum_category WHERE parent_id = :parent ORDER BY position', ['parent' => $parentId]);
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, int>
     */
    private function ranks(string $sql, array $parameters): array
    {
        $ranks = [];

        foreach ($this->em->getConnection()->fetchAllAssociative($sql, $parameters) as $row) {
            $ranks[(string) $row['name']] = (int) $row['position'];
        }

        return $ranks;
    }
}
