<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Forum\UseCase\Query;

use App\Application\Forum\ReadModel\CategoryItem;
use App\Application\Forum\UseCase\Query\DisplayListCategory\DisplayListCategoryQuery;
use App\Application\Forum\UseCase\Query\DisplayListCategory\DisplayListCategoryQueryHandler;
use App\Tests\Application\Unit\Forum\ForumIds;
use App\Tests\Application\Unit\Forum\ForumTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayListCategoryTest extends TestCase
{
    use ForumTestTrait;

    protected function setUp(): void
    {
        $this->setUpForum();
    }

    /**
     * Une racine additionne l'activité de ses sous-catégories ; son dernier message est le plus
     * récent de la famille, la date puis l'identifiant départageant.
     */
    public function testTheRootsAddUpTheirSubcategories(): void
    {
        $this->storeCategory(ForumIds::GAMES, 'Games', null, 1, topicCount: 1);
        $this->storeCategory(ForumIds::PC, 'PC', ForumIds::GAMES, 1, topicCount: 2);
        $this->storeCategory(ForumIds::CONSOLES, 'Consoles', ForumIds::GAMES, 2, topicCount: 3);
        $this->knowActivity(ForumIds::GAMES, 4, $this->lastPost('330e8400-e29b-41d4-a716-446655440010', ForumIds::TOPIC, ForumIds::MEMBER, '2026-01-05 10:00:00'));
        $this->knowActivity(ForumIds::PC, 5, $this->lastPost('330e8400-e29b-41d4-a716-446655440011', ForumIds::TOPIC, ForumIds::MEMBER, '2026-01-06 10:00:00'));
        $this->knowActivity(ForumIds::CONSOLES, 6, $this->lastPost('330e8400-e29b-41d4-a716-446655440012', ForumIds::TOPIC, ForumIds::OTHER_MEMBER, '2026-01-06 10:00:00'));

        $roots = $this->handler()->handle(new DisplayListCategoryQuery())->items;

        $this->assertSame(['Games', 'Misc'], array_map(static fn (CategoryItem $item): string => $item->name, $roots));
        $games = $roots[0];
        $this->assertSame(['PC', 'Consoles'], array_map(static fn (CategoryItem $item): string => $item->name, $games->children));
        $this->assertSame(1, $games->topicCount);
        $this->assertSame(6, $games->totalTopicCount);
        $this->assertSame(4, $games->postCount);
        $this->assertSame(15, $games->totalPostCount);
        $this->assertSame('330e8400-e29b-41d4-a716-446655440012', $games->lastPost?->postId);
        $this->assertSame('other', $games->lastPost->author?->username);
        $this->assertSame(2, $games->children[0]->totalTopicCount, 'a subcategory has only its own');
        $this->assertSame(0, $roots[1]->totalPostCount);
        $this->assertNull($roots[1]->lastPost);
        $this->assertCount(1, $this->authors->calls, 'one directory call for the whole page');
    }

    public function testAnOlderChildLastPostLeavesTheRootOne(): void
    {
        $this->knowActivity(ForumIds::GAMES, 1, $this->lastPost('330e8400-e29b-41d4-a716-446655440010', ForumIds::TOPIC, ForumIds::MEMBER, '2026-01-05 10:00:00'));
        $this->knowActivity(ForumIds::PC, 1, $this->lastPost('330e8400-e29b-41d4-a716-446655440011', ForumIds::TOPIC, ForumIds::MEMBER, '2026-01-04 10:00:00'));
        $this->knowActivity(ForumIds::CONSOLES, 1, $this->lastPost('330e8400-e29b-41d4-a716-446655440009', ForumIds::TOPIC, ForumIds::MEMBER, '2026-01-05 10:00:00'));

        $games = $this->handler()->handle(new DisplayListCategoryQuery())->items[0];

        $this->assertSame('330e8400-e29b-41d4-a716-446655440010', $games->lastPost?->postId);
    }

    public function testARootWithoutPostsShowsItsSubcategoryLastPost(): void
    {
        $this->knowActivity(ForumIds::PC, 1, $this->lastPost('330e8400-e29b-41d4-a716-446655440011', ForumIds::TOPIC, ForumIds::MEMBER, '2026-01-04 10:00:00'));

        $games = $this->handler()->handle(new DisplayListCategoryQuery())->items[0];

        $this->assertSame('330e8400-e29b-41d4-a716-446655440011', $games->lastPost?->postId);
        $this->assertSame('member', $games->lastPost->author?->username);
    }

    /**
     * @param array<string, list<string>> $expected sous-catégories trouvées, par racine
     */
    #[DataProvider('provideSearches')]
    public function testASearchKeepsWhatItFindsAndTheRootOfAFoundSubcategory(string $search, array $expected): void
    {
        $this->storeCategory(ForumIds::GAMES, 'Games', null, 1, topicCount: 1);
        $this->storeCategory(ForumIds::PC, 'PC', ForumIds::GAMES, 1, topicCount: 2, description: 'Écrans et claviers');

        $roots = $this->handler()->handle(new DisplayListCategoryQuery($search))->items;

        $found = [];
        foreach ($roots as $root) {
            $found[$root->name] = array_map(static fn (CategoryItem $item): string => $item->name, $root->children);

            if ('Games' === $root->name) {
                $this->assertSame(3, $root->totalTopicCount, 'the totals still count the whole branch');
            }
        }

        $this->assertSame($expected, $found);
    }

    /**
     * @return iterable<string, array{string, array<string, list<string>>}>
     */
    public static function provideSearches(): iterable
    {
        yield 'blank' => ['  ', ['Games' => ['PC', 'Consoles'], 'Misc' => []]];
        yield 'a subcategory' => ['CONSOLÉ', ['Games' => ['Consoles']]];
        yield 'a description' => ['ecran', ['Games' => ['PC']]];
        yield 'a root alone' => ['game', ['Games' => []]];
        yield 'nothing' => ['music', []];
    }

    public function testTheListIsCachedUnderTheCategoryTag(): void
    {
        $query = new DisplayListCategoryQuery();

        $this->assertSame('forum-category-list', $query->cacheKey());
        $this->assertNotSame($query->cacheKey(), new DisplayListCategoryQuery('pc')->cacheKey());
        $this->assertNotSame(new DisplayListCategoryQuery('misc')->cacheKey(), new DisplayListCategoryQuery('pc')->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['forum'], $query->cacheTags());
    }

    private function handler(): DisplayListCategoryQueryHandler
    {
        return new DisplayListCategoryQueryHandler($this->categories, $this->activity, $this->authors);
    }
}
