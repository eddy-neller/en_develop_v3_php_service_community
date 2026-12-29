<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Forum;

use App\Application\Forum\Port\CategoryRepositoryInterface;
use App\Application\Forum\Port\PostRepositoryInterface;
use App\Application\Forum\Port\TopicRepositoryInterface;
use App\Application\Forum\UseCase\Command\ForgetForumAuthor\ForgetForumAuthorCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ForumTest extends BaseTest
{
    private const string CATEGORIES = self::URL_API . 'community/forum/categories';

    private const string TOPICS = self::URL_API . 'community/forum/topics';

    private const string POSTS = self::URL_API . 'community/forum/posts';

    private const string GAMES = self::CATEGORIES . '/' . ForumTestDataSeeder::GAMES_ID;

    private const string PC = self::CATEGORIES . '/' . ForumTestDataSeeder::PC_ID;

    private const string WELCOME = self::TOPICS . '/' . ForumTestDataSeeder::WELCOME_ID;

    private const string REPLY = self::POSTS . '/' . ForumTestDataSeeder::REPLY_ID;

    private const string WELCOME_POST = self::POSTS . '/' . ForumTestDataSeeder::WELCOME_POST_ID;

    private const string CLOSED = self::TOPICS . '/' . ForumTestDataSeeder::CLOSED_ID;

    private const string MISC = self::CATEGORIES . '/' . ForumTestDataSeeder::MISC_ID;

    private const string UNKNOWN_ID = '550e8400-e29b-41d4-a716-446655440099';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $categories = $container->get(CategoryRepositoryInterface::class);
        $topics = $container->get(TopicRepositoryInterface::class);
        $posts = $container->get(PostRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (
            !$categories instanceof CategoryRepositoryInterface
            || !$topics instanceof TopicRepositoryInterface
            || !$posts instanceof PostRepositoryInterface
            || !$transactional instanceof TransactionalInterface
        ) {
            throw new RuntimeException('Forum test data services not found.');
        }

        $userIds = [];
        foreach (['user_member', 'user_member_1'] as $username) {
            $userIds[$username] = $this->userIdOf($username);
        }

        new ForumTestDataSeeder($categories, $topics, $posts, $transactional, $this->getManager()->getConnection())->seed($userIds);
        $this->getManager()->clear();
    }

    // ------------------------------------------------------------------ catégories

    public function testColCategoryListsTheRootsWithTheirSubcategoriesAndActivity(): void
    {
        $roots = $this->ok(Request::METHOD_GET, self::CATEGORIES);

        self::assertSame(['Games', 'Misc'], array_column($roots, 'name'));
        $games = $roots[0];
        self::assertSame(0, $games['nbTopic']);
        self::assertSame(1, $games['nbTopicTotal']);
        self::assertSame(2, $games['nbPostTotal']);
        self::assertSame(['PC'], array_column($games['children'], 'name'));
        self::assertSame(1, $games['children'][0]['nbTopic']);
        self::assertSame(ForumTestDataSeeder::REPLY_ID, $games['lastPost']['id'] ?? null);
        self::assertSame('Welcome', $games['lastPost']['topicTitle'] ?? null);
        self::assertSame($this->userIdOf('user_member_1'), $games['lastPost']['member']['userAccountId'] ?? null);
        self::assertArrayNotHasKey('parentId', $games, 'a null field is left out');
    }

    public function testColCategorySearchesASubcategoryUnderItsRoot(): void
    {
        $found = $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['q' => 'pc']]);

        self::assertSame(['Games'], array_column($found, 'name'));
        self::assertSame(['PC'], array_column($found[0]['children'], 'name'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['q' => 'music']]));
    }

    public static function provideCategorySearches(): Generator
    {
        $all = ['Games' => ['PC'], 'Misc' => []];

        yield 'Without accents nor spaces around' => [' gâMES ', ['Games' => []]];
        yield 'Blank' => ['  ', $all];
        yield 'Unreadable' => ["\xFF", $all];
        yield 'Percent searched as it is' => ['%', []];
        yield 'Several searches' => [['pc'], $all];
    }

    /**
     * @param string|list<string>         $search
     * @param array<string, list<string>> $expected
     */
    #[DataProvider('provideCategorySearches')]
    public function testColCategorySearch(string|array $search, array $expected): void
    {
        self::assertSame($expected, $this->layout(['q' => $search]));
    }

    public function testGetCategoryShowsItsSubcategories(): void
    {
        $games = $this->ok(Request::METHOD_GET, self::GAMES);

        self::assertSame('games', $games['slug']);
        self::assertSame(1, $games['position']);
        self::assertSame([ForumTestDataSeeder::PC_ID], array_column($games['children'], 'id'));

        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, ['headers' => ['Accept-Language' => 'fr']], message: 'Catégorie du forum introuvable.');
    }

    public function testGetSubcategoryNamesItsParentAndItsLastPost(): void
    {
        $pc = $this->ok(Request::METHOD_GET, self::CATEGORIES . '/' . strtoupper(ForumTestDataSeeder::PC_ID));

        self::assertSame([ForumTestDataSeeder::PC_ID, ForumTestDataSeeder::GAMES_ID, []], [$pc['id'], $pc['parentId'], $pc['children']]);
        self::assertSame([1, 2, 1, 2], [$pc['nbTopic'], $pc['nbPost'], $pc['nbTopicTotal'], $pc['nbPostTotal']]);
        self::assertSame(ForumTestDataSeeder::REPLY_ID, $pc['lastPost']['id'] ?? null);
        self::assertArrayNotHasKey('description', $pc);
    }

    public static function provideAcceptedCategories(): Generator
    {
        yield 'Shortest texts' => [['name' => 'Ab', 'description' => 'xy'], 'ab', 3];
        yield 'Longest texts, with accents' => [['name' => str_repeat('é', 100), 'description' => str_repeat('é', 200)], str_repeat('e', 100), 3];
        yield 'After the last rank' => [['name' => 'Retro', 'position' => 99999999999], 'retro', 3];
        yield 'Subcategory' => [['name' => 'Consoles', 'parentId' => ForumTestDataSeeder::GAMES_ID], 'consoles', 2];
        yield 'Subcategory first' => [['name' => 'Consoles', 'parentId' => ForumTestDataSeeder::GAMES_ID, 'position' => 1], 'consoles', 1];
        // Le nom n'est unique que parmi les sœurs.
        yield 'Name used under another parent' => [['name' => 'PC'], 'pc', 3];
        yield 'What cannot be chosen' => [['name' => 'Retro', 'slug' => 'mine', 'nbTopic' => 9], 'retro', 3];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideAcceptedCategories')]
    public function testPostCategoryKeepsTheTextsAsWritten(array $payload, string $slug, int $position): void
    {
        $category = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => $payload], 'user_admin', Response::HTTP_CREATED);

        self::assertSame([$payload['name'], $payload['description'] ?? null, $payload['parentId'] ?? null], [$category['name'], $category['description'] ?? null, $category['parentId'] ?? null]);
        self::assertSame([$slug, $position, 0], [$category['slug'], $category['position'], $category['nbTopic']]);
    }

    public function testPostCategoryAsTheAdministratorTakesTheRequestedRank(): void
    {
        $category = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => [
            'name' => 'Announcements',
            'description' => 'Read me first.',
            'position' => 1,
        ]], 'user_admin', Response::HTTP_CREATED);

        self::assertSame('announcements', $category['slug']);
        self::assertSame(1, $category['position']);
        self::assertSame(['Announcements', 'Games', 'Misc'], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'name'));
    }

    public static function providePostCategoryFailures(): Generator
    {
        yield 'Visitor' => [null, ['name' => 'Retro'], Response::HTTP_UNAUTHORIZED, null];
        yield 'Moderator' => ['user_moder', ['name' => 'Retro'], Response::HTTP_FORBIDDEN, null];
        yield 'Too short name' => ['user_admin', ['name' => 'R'], Response::HTTP_UNPROCESSABLE_ENTITY, 'name: The name must be at least 2 characters long.'];
        yield 'Name without a letter or a digit' => ['user_admin', ['name' => '!!!'], Response::HTTP_UNPROCESSABLE_ENTITY, 'The title or name must contain at least one letter or digit.'];
        yield 'Too long texts' => ['user_admin', ['name' => str_repeat('é', 101), 'description' => str_repeat('é', 201)], Response::HTTP_UNPROCESSABLE_ENTITY, "name: The name must be at most 100 characters long.\ndescription: The description must be at most 200 characters long."];
        yield 'Empty description' => ['user_admin', ['name' => 'Retro', 'description' => ''], Response::HTTP_UNPROCESSABLE_ENTITY, 'description: The description must be at least 2 characters long.'];
        yield 'Only spaces' => ['user_admin', ['name' => '   ', 'description' => '   '], Response::HTTP_UNPROCESSABLE_ENTITY, "name: This value should not be blank.\nname: The name must be at least 2 characters long.\ndescription: The description must be at least 2 characters long."];
        yield 'Too short without its spaces' => ['user_admin', ['name' => ' R '], Response::HTTP_UNPROCESSABLE_ENTITY, 'name: The name must be at least 2 characters long.'];
        yield 'Nothing' => ['user_admin', [], Response::HTTP_UNPROCESSABLE_ENTITY, 'name: This value should not be blank.'];
        yield 'Name is null' => ['user_admin', ['name' => null], Response::HTTP_BAD_REQUEST, null];
        yield 'Rank is a text' => ['user_admin', ['name' => 'Retro', 'position' => '1'], Response::HTTP_BAD_REQUEST, null];
        yield 'Zero rank' => ['user_admin', ['name' => 'Retro', 'position' => 0], Response::HTTP_UNPROCESSABLE_ENTITY, 'position: This value should be positive.'];
        yield 'Sibling name' => ['user_admin', ['name' => 'Misc'], Response::HTTP_CONFLICT, 'A sibling forum category already has this name.'];
        yield 'Sibling name, written otherwise' => ['user_admin', ['name' => 'pc!', 'parentId' => ForumTestDataSeeder::GAMES_ID], Response::HTTP_CONFLICT, 'A sibling forum category already has this name.'];
        yield 'Empty parent' => ['user_admin', ['name' => 'Retro', 'parentId' => ''], Response::HTTP_UNPROCESSABLE_ENTITY, 'parentId: This value should not be blank.'];
        yield 'Parent of an unused UUID version' => ['user_admin', ['name' => 'Retro', 'parentId' => '01890a5d-ac96-774b-bcce-b302099a8057'], Response::HTTP_UNPROCESSABLE_ENTITY, 'parentId: This value is not a valid UUID.'];
        yield 'Third level' => ['user_admin', ['name' => 'Retro', 'parentId' => ForumTestDataSeeder::PC_ID], Response::HTTP_UNPROCESSABLE_ENTITY, 'A subcategory cannot hold subcategories: choose a root category as parent.'];
        yield 'Unknown parent' => ['user_admin', ['name' => 'Retro', 'parentId' => self::UNKNOWN_ID], Response::HTTP_NOT_FOUND, 'The parent forum category does not exist.'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('providePostCategoryFailures')]
    public function testPostCategoryFailures(?string $username, array $payload, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_POST, self::CATEGORIES, $code, ['json' => $payload], $username, $message);
    }

    public function testPatchCategoryMovesASubcategoryUnderAnotherRoot(): void
    {
        $pc = $this->patch(self::PC, ['parentId' => ForumTestDataSeeder::MISC_ID, 'description' => 'Desktops and laptops.'], 'user_admin');

        self::assertSame(ForumTestDataSeeder::MISC_ID, $pc['parentId']);
        self::assertSame('Desktops and laptops.', $pc['description']);
        self::assertSame(1, $pc['position']);

        $roots = $this->ok(Request::METHOD_GET, self::CATEGORIES);
        self::assertSame([], $roots[0]['children']);
        self::assertSame(2, $roots[1]['nbTopicTotal'], 'Misc now holds the PC topic too');
    }

    public function testPatchCategoryChangesOnlyWhatIsSent(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::PC);
        self::assertSame($before, $this->patch(self::PC, [], 'user_admin'));
        self::assertSame($before, $this->patch(self::PC, ['name' => null, 'position' => null, 'description' => null], 'user_admin'));

        $pc = $this->patch(self::PC, ['name' => 'Computers', 'description' => 'Desktops.'], 'user_admin');
        self::assertSame(['Computers', 'computers', 'Desktops.', ForumTestDataSeeder::GAMES_ID], [$pc['name'], $pc['slug'], $pc['description'], $pc['parentId']]);

        self::assertSame('Desktops.', $this->patch(self::PC, ['name' => 'COMPUTERS'], 'user_admin')['description'] ?? null, 'Its own name is free.');
        self::assertArrayNotHasKey('description', $this->patch(self::PC, ['description' => null], 'user_admin'));
    }

    /**
     * Les rangs restent sans trou ni doublon.
     */
    public function testPatchCategoryReordersItsSiblings(): void
    {
        $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => ['name' => 'Retro']], 'user_admin', Response::HTTP_CREATED);

        self::assertSame(1, $this->patch(self::MISC, ['position' => 1], 'user_admin')['position']);
        self::assertSame(['Misc', 'Games', 'Retro'], array_keys($this->layout()));

        self::assertSame(3, $this->patch(self::MISC, ['position' => 99], 'user_admin')['position']);
        self::assertSame(['Games', 'Retro', 'Misc'], array_keys($this->layout()));

        self::assertSame(1, $this->patch(self::MISC, ['parentId' => ForumTestDataSeeder::GAMES_ID, 'position' => 1], 'user_admin')['position']);
        self::assertSame(['Games' => ['Misc', 'PC'], 'Retro' => []], $this->layout());

        $pc = $this->patch(self::PC, ['parentId' => null], 'user_admin');
        self::assertArrayNotHasKey('parentId', $pc);
        self::assertSame(['Games' => ['Misc'], 'Retro' => [], 'PC' => []], $this->layout());
        self::assertSame([1, 2, 3], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'position'));
    }

    /**
     * Les espaces autour d'un texte sont retirés, et ne comptent pas dans sa longueur.
     */
    public function testTheSpacesAroundTheTextsOfACategoryAreRemoved(): void
    {
        $texts = ['name' => str_repeat('b', 100), 'description' => str_repeat('é', 200)];
        $spaced = array_map(static fn (string $text): string => ' ' . $text . "\n", $texts);

        $category = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => $spaced], 'user_admin', Response::HTTP_CREATED);
        self::assertSame($texts, ['name' => $category['name'], 'description' => $category['description']]);

        $category = $this->patch(self::PC, $spaced, 'user_admin');
        self::assertSame($texts, ['name' => $category['name'], 'description' => $category['description']]);
    }

    public static function providePatchCategoryFailures(): Generator
    {
        yield 'Visitor' => [null, self::PC, ['name' => 'Retro'], Response::HTTP_UNAUTHORIZED, null];
        yield 'Moderator' => ['user_moder', self::PC, ['name' => 'Retro'], Response::HTTP_FORBIDDEN, null];
        yield 'Unknown' => ['user_admin', self::CATEGORIES . '/' . self::UNKNOWN_ID, ['name' => 'Retro'], Response::HTTP_NOT_FOUND, 'Catégorie du forum introuvable.'];
        yield 'Unknown parent' => ['user_admin', self::PC, ['parentId' => self::UNKNOWN_ID], Response::HTTP_NOT_FOUND, null];
        yield 'Name of a sibling' => ['user_admin', self::MISC, ['name' => 'GAMES'], Response::HTTP_CONFLICT, null];
        yield 'Too short name' => ['user_admin', self::PC, ['name' => 'R'], Response::HTTP_UNPROCESSABLE_ENTITY, 'name: Le nom doit contenir au moins 2 caractères.'];
        yield 'Too short name without its spaces' => ['user_admin', self::PC, ['name' => ' R '], Response::HTTP_UNPROCESSABLE_ENTITY, 'name: Le nom doit contenir au moins 2 caractères.'];
        yield 'Zero rank' => ['user_admin', self::PC, ['position' => 0], Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Empty parent' => ['user_admin', self::PC, ['parentId' => ''], Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Under itself' => ['user_admin', self::MISC, ['parentId' => ForumTestDataSeeder::MISC_ID], Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Under a subcategory' => ['user_admin', self::MISC, ['parentId' => ForumTestDataSeeder::PC_ID], Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'With its subcategories under a root' => ['user_admin', self::GAMES, ['parentId' => ForumTestDataSeeder::MISC_ID], Response::HTTP_UNPROCESSABLE_ENTITY, null];
    }

    /**
     * Tout ou rien : rien ne change après un refus.
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('providePatchCategoryFailures')]
    public function testPatchCategoryFailures(?string $username, string $url, array $payload, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH, 'Accept-Language' => 'fr'], 'json' => $payload], $username, $message);

        self::assertSame(['Games' => ['PC'], 'Misc' => []], $this->layout());
    }

    /**
     * Le nom devient libre dans la fratrie d'arrivée seulement si aucune sœur ne le porte.
     */
    public function testPatchCategoryCannotBringItsNameAmongSiblingsThatUseIt(): void
    {
        $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => ['name' => 'PC']], 'user_admin', Response::HTTP_CREATED);

        $this->fails(Request::METHOD_PATCH, self::PC, Response::HTTP_CONFLICT, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['parentId' => null]], 'user_admin', 'A sibling forum category already has this name.');
        self::assertArrayNotHasKey('parentId', $this->patch(self::PC, ['parentId' => null, 'name' => 'Computers'], 'user_admin'));
    }

    public function testDeleteCategoryIsForTheAdministratorAndClosesTheRanks(): void
    {
        $this->fails(Request::METHOD_DELETE, self::PC, Response::HTTP_UNAUTHORIZED);
        $this->fails(Request::METHOD_DELETE, self::PC, Response::HTTP_FORBIDDEN, [], 'user_moder');
        $this->fails(Request::METHOD_DELETE, self::CATEGORIES . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, [], 'user_admin', 'Forum category not found.');

        $first = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => ['name' => 'Retro', 'position' => 1]], 'user_admin', Response::HTTP_CREATED);
        $this->ok(Request::METHOD_DELETE, self::CATEGORIES . '/' . $first['id'], [], 'user_admin', Response::HTTP_NO_CONTENT);
        self::assertSame([1, 2], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'position'));
    }

    public function testDeleteCategoryRefusesANonEmptyOneAndTakesAnEmptyOne(): void
    {
        $this->fails(Request::METHOD_DELETE, self::GAMES, Response::HTTP_CONFLICT, [], 'user_admin');
        $this->fails(Request::METHOD_DELETE, self::PC, Response::HTTP_CONFLICT, [], 'user_admin');

        $created = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => ['name' => 'Retro']], 'user_admin', Response::HTTP_CREATED);
        $this->ok(Request::METHOD_DELETE, self::CATEGORIES . '/' . $created['id'], [], 'user_admin', Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/' . $created['id'], Response::HTTP_NOT_FOUND);
    }

    // ------------------------------------------------------------------ sujets

    public function testColTopicListsTheLatestTopicsWithTheirLastPost(): void
    {
        $topics = $this->ok(Request::METHOD_GET, self::TOPICS);

        self::assertSame(['Old news', 'Welcome'], array_column($topics, 'title'));
        self::assertSame(2, $topics[1]['nbPost']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_member'), 'username' => 'member'], $topics[1]['member']);
        self::assertSame(ForumTestDataSeeder::REPLY_ID, $topics[1]['lastPost']['id'] ?? null);
        self::assertArrayNotHasKey('initialPost', $topics[1], 'a list carries no initial post');
    }

    public function testColTopicListsACategoryAloneOrWithItsSubcategoriesAndFilters(): void
    {
        self::assertSame([], $this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['category' => ForumTestDataSeeder::GAMES_ID]]));
        self::assertSame(['Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['category' => ForumTestDataSeeder::PC_ID]]), 'title'));
        self::assertSame(['Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['category' => ForumTestDataSeeder::GAMES_ID, 'includeSubcategories' => 'true']]), 'title'));
        self::assertSame(['Old news'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['closed' => 'true']]), 'title'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['pinned' => '1']]));
        self::assertSame(['Old news', 'Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['closed' => '', 'pinned' => '']]), 'title'));
        self::assertSame(['Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['q' => 'WÉLC']]), 'title'));
        self::assertSame(['Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['q' => 'MEMBER']]), 'title'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['q' => 'welcome', 'closed' => 'true']]));
        $this->fails(Request::METHOD_GET, self::TOPICS, Response::HTTP_NOT_FOUND, ['query' => ['category' => self::UNKNOWN_ID]]);
        $this->fails(Request::METHOD_GET, self::TOPICS . '?category=nope', Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'category: This value is not a valid UUID.');
        self::assertCount(2, $this->ok(Request::METHOD_GET, self::TOPICS . '?category='));
    }

    public static function provideTopicQueries(): Generator
    {
        $all = ['Old news', 'Welcome'];

        yield 'First page' => [['itemsPerPage' => '1'], ['Old news'], '2', '2'];
        yield 'Second page' => [['itemsPerPage' => '1', 'page' => '2'], ['Welcome'], '2', '2'];
        yield 'After the last page' => [['page' => '9'], [], '2', '1'];
        yield 'Unreadable page' => [['page' => 'abc'], $all, '2', '1'];
        yield 'Unreadable flags' => [['pinned' => 'abc', 'closed' => ['true']], $all, '2', '1'];
        yield 'Open ones' => [['closed' => 'false'], ['Welcome'], '1', '1'];
        yield 'Unreadable subcategories' => [['category' => ForumTestDataSeeder::GAMES_ID, 'includeSubcategories' => 'abc'], [], '0', '0'];
        yield 'Category in upper case' => [['category' => strtoupper(ForumTestDataSeeder::PC_ID)], ['Welcome'], '1', '1'];
        yield 'Subcategories of nothing' => [['includeSubcategories' => 'true'], $all, '2', '1'];
        yield 'Search in a category' => [['q' => 'news', 'category' => ForumTestDataSeeder::PC_ID], [], '0', '0'];
        yield 'Blank search' => [['q' => '  '], $all, '2', '1'];
        yield 'Unreadable search' => [['q' => "\xFF"], $all, '2', '1'];
        yield 'Percent searched as it is' => [['q' => '%'], [], '0', '0'];
        yield 'Posts are not searched' => [['q' => 'everyone'], [], '0', '0'];
        yield 'The order cannot be changed' => [['order' => ['title' => 'desc']], $all, '2', '1'];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expected
     */
    #[DataProvider('provideTopicQueries')]
    public function testColTopicFiltersAndPages(array $query, array $expected, string $total, string $pages): void
    {
        $response = $this->request(Request::METHOD_GET, self::TOPICS, ['query' => $query]);

        self::assertNotNull($response);
        self::assertSame($expected, array_column($response->toArray(), 'title'));
        self::assertSame([$total, $pages], [$response->getHeaders()['x-total-count'][0], $response->getHeaders()['x-total-pages'][0]]);
    }

    /**
     * Une réponse fait remonter son sujet ; un sujet épinglé reste devant.
     */
    public function testColTopicPutsPinnedOnesThenTheLatestAnsweredFirst(): void
    {
        $this->ok(Request::METHOD_POST, self::POSTS, ['json' => ['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => 'Glad to be here.']], 'user_member', Response::HTTP_CREATED);
        self::assertSame(['Welcome', 'Old news'], array_column($this->ok(Request::METHOD_GET, self::TOPICS), 'title'));

        $this->moderate('pin', ForumTestDataSeeder::CLOSED_ID);
        self::assertSame(['Old news', 'Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS), 'title'));
    }

    public function testGetTopicShowsItsInitialPostWithTheAuthorsProfile(): void
    {
        $topic = $this->ok(Request::METHOD_GET, self::WELCOME);

        self::assertSame(ForumTestDataSeeder::PC_ID, $topic['categoryId']);
        self::assertFalse($topic['closed']);
        self::assertSame('Hello everyone!', $topic['initialPost']['content'] ?? null);
        self::assertSame([
            'userAccountId' => $this->userIdOf('user_member'),
            'username' => 'member',
            'quote' => 'Carpe diem',
            'signature' => 'Member signature',
            'userbarUrl' => '/uploads/images/community/userbar/' . ForumTestDataSeeder::USERBAR,
            'nbPost' => 1,
        ], $topic['initialPost']['member'] ?? null);
    }

    public function testPostTopicAsAMemberCountsItInItsCategory(): void
    {
        $topic = $this->ok(Request::METHOD_POST, self::TOPICS, ['json' => [
            'categoryId' => ForumTestDataSeeder::GAMES_ID,
            'title' => 'Best games of the year',
            'content' => 'What did you play?',
        ]], 'user_member', Response::HTTP_CREATED);

        self::assertSame('best-games-of-the-year', $topic['slug']);
        self::assertSame(1, $topic['nbPost']);
        self::assertSame($topic['initialPost']['id'] ?? null, $topic['lastPost']['id'] ?? null);
        self::assertSame(2, $topic['initialPost']['member']['nbPost'] ?? null);

        $games = $this->ok(Request::METHOD_GET, self::GAMES);
        self::assertSame(1, $games['nbTopic']);
        self::assertSame($topic['id'], $games['lastPost']['topicId'] ?? null);
    }

    public static function provideAcceptedTopics(): Generator
    {
        yield 'Shortest texts' => ['abcde', 'fghij', 'abcde'];
        yield 'Longest texts, with accents' => [str_repeat('é', 80), str_repeat('é', 1000), str_repeat('e', 80)];
        yield 'Markup, lines and emoji' => ['A <b>good</b> one 👋', "One\r\n\t<i>two</i> 👋", 'a-b-good-b-one'];
        // Deux sujets peuvent porter le même titre.
        yield 'Title of another topic' => ['Welcome', 'Welcome again.', 'welcome'];
    }

    /**
     * L'auteur est celui qui écrit ; l'état et les compteurs ne se demandent pas.
     */
    #[DataProvider('provideAcceptedTopics')]
    public function testPostTopicKeepsTheTextsAsWritten(string $title, string $content, string $slug): void
    {
        $topic = $this->ok(Request::METHOD_POST, self::TOPICS, ['json' => [
            'categoryId' => ForumTestDataSeeder::PC_ID,
            'title' => $title,
            'content' => $content,
            'pinned' => true,
            'closed' => true,
            'nbView' => 50,
            'authorId' => $this->userIdOf('user_admin'),
        ]], 'user_member', Response::HTTP_CREATED);

        self::assertSame([$title, $slug, $content], [$topic['title'], $topic['slug'], $topic['initialPost']['content'] ?? null]);
        self::assertSame([false, false, 0], [$topic['pinned'], $topic['closed'], $topic['nbView']]);
        self::assertSame($this->userIdOf('user_member'), $topic['member']['userAccountId'] ?? null);
        self::assertSame([$title, $content], [$this->ok(Request::METHOD_GET, self::TOPICS . '/' . $topic['id'])['title'], $this->ok(Request::METHOD_GET, self::POSTS . '/' . $topic['initialPost']['id'])['content']]);
    }

    public static function provideInvalidTopics(): Generator
    {
        yield 'Everything, in French' => [
            ['categoryId' => 'x', 'title' => 'x', 'content' => 'x'],
            "categoryId: Cette valeur n'est pas un UUID valide.\ntitle: Le titre doit contenir au moins 5 caractères.\ncontent: Le contenu doit contenir au moins 5 caractères.",
        ];
        yield 'Too long texts' => [
            ['title' => str_repeat('é', 81), 'content' => str_repeat('é', 1001)],
            "title: Le titre doit contenir au plus 80 caractères.\ncontent: Le contenu doit contenir au plus 1000 caractères.",
        ];
        yield 'Only spaces' => [
            ['title' => '      ', 'content' => '      '],
            "title: Cette valeur ne doit pas être vide.\ntitle: Le titre doit contenir au moins 5 caractères.\ncontent: Cette valeur ne doit pas être vide.\ncontent: Le contenu doit contenir au moins 5 caractères.",
        ];
        yield 'Too short without their spaces' => [
            ['title' => ' abcd ', 'content' => ' abcd '],
            "title: Le titre doit contenir au moins 5 caractères.\ncontent: Le contenu doit contenir au moins 5 caractères.",
        ];
        yield 'Title without letter nor digit' => [['title' => '!!!!!'], 'Le titre ou le nom doit contenir au moins une lettre ou un chiffre.'];
        yield 'Control character' => [['title' => "Best\x01 games"], null];
        yield 'Title is null' => [['title' => null], null, Response::HTTP_BAD_REQUEST];
        yield 'Content is a number' => [['content' => 12345], null, Response::HTTP_BAD_REQUEST];
    }

    /**
     * Un refus n'est compté nulle part.
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidTopics')]
    public function testPostTopicRefusesInvalidTexts(array $payload, ?string $message, int $code = Response::HTTP_UNPROCESSABLE_ENTITY): void
    {
        $valid = ['categoryId' => ForumTestDataSeeder::PC_ID, 'title' => 'Best games', 'content' => 'What did you play?'];

        $this->fails(Request::METHOD_POST, self::TOPICS, $code, ['headers' => ['Accept-Language' => 'fr'], 'json' => $payload + $valid], 'user_member', $message);

        self::assertSame(1, $this->ok(Request::METHOD_GET, self::PC)['nbTopic']);
    }

    public static function providePostTopicFailures(): Generator
    {
        yield 'Visitor' => [null, ForumTestDataSeeder::PC_ID, 'Best games', Response::HTTP_UNAUTHORIZED];
        yield 'Too short title' => ['user_member', ForumTestDataSeeder::PC_ID, 'Best', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Unknown category' => ['user_member', self::UNKNOWN_ID, 'Best games', Response::HTTP_NOT_FOUND];
    }

    #[DataProvider('providePostTopicFailures')]
    public function testPostTopicFailures(?string $username, string $categoryId, string $title, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::TOPICS, $code, ['json' => ['categoryId' => $categoryId, 'title' => $title, 'content' => 'What did you play?']], $username);
    }

    public static function provideTopicEditors(): Generator
    {
        yield 'Author' => ['user_member'];
        yield 'Moderator' => ['user_moder'];
    }

    #[DataProvider('provideTopicEditors')]
    public function testPatchTopicByItsAuthorOrAModerator(string $username): void
    {
        $topic = $this->patch(self::WELCOME, ['title' => 'Welcome aboard', 'content' => 'Hello and welcome!'], $username);

        self::assertSame('Welcome aboard', $topic['title']);
        self::assertSame('Hello and welcome!', $topic['initialPost']['content'] ?? null);
        self::assertSame($topic, $this->ok(Request::METHOD_GET, self::WELCOME), 'What is answered is what is stored.');
    }

    public function testTheSpacesAroundTheTextsOfATopicAreRemoved(): void
    {
        $texts = ['title' => str_repeat('b', 80), 'content' => str_repeat('é', 1000)];
        $spaced = array_map(static fn (string $text): string => ' ' . $text . "\n", $texts);

        $opened = $this->ok(Request::METHOD_POST, self::TOPICS, ['json' => ['categoryId' => ForumTestDataSeeder::PC_ID] + $spaced], 'user_member', Response::HTTP_CREATED);

        foreach ([$opened, $this->patch(self::WELCOME, $spaced, 'user_member')] as $topic) {
            self::assertSame($texts, ['title' => $topic['title'], 'content' => $topic['initialPost']['content'] ?? null]);
        }
    }

    public function testPatchTopicChangesOnlyWhatIsSent(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::WELCOME);

        self::assertSame($before, $this->patch(self::WELCOME, [], 'user_member'));
        self::assertSame($before, $this->patch(self::WELCOME, ['title' => null, 'content' => null, 'pinned' => true, 'closed' => true, 'categoryId' => ForumTestDataSeeder::MISC_ID], 'user_member'));

        $after = $this->patch(self::WELCOME, ['content' => 'Hello again!'], 'user_member');
        self::assertSame(['Welcome', 'Hello again!'], [$after['title'], $after['initialPost']['content'] ?? null]);
        self::assertSame($before['lastPost'], $after['lastPost'], 'A correction is not a new post.');
        self::assertSame($after, $this->ok(Request::METHOD_GET, self::WELCOME));
    }

    /**
     * Fermer n'arrête que les réponses : le sujet et ses messages se corrigent encore.
     */
    public function testAClosedTopicIsStillCorrectedByItsAuthor(): void
    {
        $topic = $this->patch(self::CLOSED, ['title' => 'Older news'], 'user_member_1');
        self::assertSame(['Older news', 'older-news', true], [$topic['title'], $topic['slug'], $topic['closed']]);

        self::assertSame('Still here.', $this->patch(self::POSTS . '/' . ForumTestDataSeeder::CLOSED_POST_ID, ['content' => 'Still here.'], 'user_member_1')['content']);
    }

    public function testMoveTopicToItsOwnCategoryChangesNothing(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::PC);

        $this->patch(self::WELCOME . '/move', ['categoryId' => ForumTestDataSeeder::PC_ID], 'user_moder');

        self::assertSame($before, $this->ok(Request::METHOD_GET, self::PC));
    }

    public function testMoveTopicByAModeratorCarriesItsPosts(): void
    {
        $topic = $this->patch(self::WELCOME . '/move', ['categoryId' => ForumTestDataSeeder::MISC_ID], 'user_moder');

        self::assertSame(ForumTestDataSeeder::MISC_ID, $topic['categoryId']);
        $roots = $this->ok(Request::METHOD_GET, self::CATEGORIES);
        self::assertSame(0, $roots[0]['nbPostTotal']);
        self::assertSame(3, $roots[1]['nbPost']);
    }

    public function testModerateTopicsPinsSeveralAtOnce(): void
    {
        $result = $this->ok(Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => [
            'action' => 'pin',
            'topics' => [ForumTestDataSeeder::WELCOME_ID, ForumTestDataSeeder::CLOSED_ID],
        ]], 'user_moder');

        self::assertSame(2, $result['count']);
        self::assertSame([true, true], array_column($result['topics'], 'pinned'));
        self::assertSame(['Old news', 'Welcome'], array_column($this->ok(Request::METHOD_GET, self::TOPICS, ['query' => ['pinned' => 'true']]), 'title'));
    }

    public static function provideModerations(): Generator
    {
        yield 'Pin' => ['pin', [true, false]];
        yield 'Unpin what is not pinned' => ['unpin', [false, false]];
        yield 'Close' => ['close', [false, true]];
        yield 'Open what is open' => ['open', [false, false]];
    }

    /**
     * @param array{bool, bool} $expected épinglé, fermé
     */
    #[DataProvider('provideModerations')]
    public function testModerateTopicChangesNothingElse(string $action, array $expected): void
    {
        $before = $this->ok(Request::METHOD_GET, self::WELCOME);

        $result = $this->moderate($action, ForumTestDataSeeder::WELCOME_ID, ForumTestDataSeeder::WELCOME_ID, strtoupper(ForumTestDataSeeder::WELCOME_ID));
        self::assertSame(1, $result['count'], 'Asked several times, counted once.');
        self::assertSame($expected, [$result['topics'][0]['pinned'], $result['topics'][0]['closed']]);

        $after = $this->ok(Request::METHOD_GET, self::WELCOME);
        self::assertSame(['pinned' => $expected[0], 'closed' => $expected[1], 'updatedAt' => $after['updatedAt']] + $before, ['pinned' => $after['pinned'], 'closed' => $after['closed'], 'updatedAt' => $after['updatedAt']] + $after);
    }

    /**
     * Les sujets reviennent dans l'ordre de la demande.
     */
    public function testModerateTopicsAnswersInTheRequestedOrder(): void
    {
        foreach ([[ForumTestDataSeeder::WELCOME_ID, ForumTestDataSeeder::CLOSED_ID], [ForumTestDataSeeder::CLOSED_ID, ForumTestDataSeeder::WELCOME_ID]] as $ids) {
            self::assertSame($ids, array_column($this->moderate('close', ...$ids)['topics'], 'id'));
        }
    }

    public static function provideModerationFailures(): Generator
    {
        $welcome = [ForumTestDataSeeder::WELCOME_ID];

        yield 'Unknown topic' => [['action' => 'pin', 'topics' => [...$welcome, self::UNKNOWN_ID]], Response::HTTP_NOT_FOUND, 'Sujet introuvable.'];
        yield 'Unknown action' => [['action' => 'PIN', 'topics' => $welcome], Response::HTTP_UNPROCESSABLE_ENTITY, "action: L'action doit être l'une des suivantes : open, close, pin, unpin."];
        yield 'No action' => [['topics' => $welcome], Response::HTTP_UNPROCESSABLE_ENTITY, 'action: Cette valeur ne doit pas être vide.'];
        yield 'No topic' => [['action' => 'pin'], Response::HTTP_UNPROCESSABLE_ENTITY, 'topics: Cette collection doit contenir 1 élément ou plus.'];
        yield 'Too many topics' => [['action' => 'pin', 'topics' => array_fill(0, 101, $welcome[0])], Response::HTTP_UNPROCESSABLE_ENTITY, 'topics: Cette collection doit contenir 100 éléments ou moins.'];
        yield 'Invalid topics' => [['action' => 'pin', 'topics' => [...$welcome, 'x', null]], Response::HTTP_UNPROCESSABLE_ENTITY, "topics[1]: Cette valeur n'est pas un UUID valide.\ntopics[2]: Cette valeur ne doit pas être vide."];
        yield 'Not a list' => [['action' => 'pin', 'topics' => $welcome[0]], Response::HTTP_BAD_REQUEST, null];
    }

    /**
     * Tout ou rien.
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideModerationFailures')]
    public function testModerationFailuresChangeNothing(array $payload, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_POST, self::TOPICS . '/moderate', $code, ['headers' => ['Accept-Language' => 'fr'], 'json' => $payload], 'user_moder', $message);

        self::assertFalse($this->ok(Request::METHOD_GET, self::WELCOME)['pinned']);
    }

    /**
     * Le corps n'est pas lu, et une vue ne date pas le sujet.
     */
    public function testIncrementIgnoresTheBodyAndDoesNotTouchTheTopic(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::WELCOME);

        foreach (['{broken', '{"nbView": 50}'] as $body) {
            $this->ok(Request::METHOD_PATCH, self::WELCOME . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH], 'body' => $body], null, Response::HTTP_NO_CONTENT);
        }

        self::assertSame(['nbView' => 2] + $before, ['nbView' => 2] + $this->ok(Request::METHOD_GET, self::WELCOME));
        self::assertSame(2, $this->ok(Request::METHOD_GET, self::WELCOME)['nbView']);
    }

    public function testIncrementCountsAnAnonymousView(): void
    {
        $this->ok(Request::METHOD_PATCH, self::WELCOME . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH]], null, Response::HTTP_NO_CONTENT);

        self::assertSame(1, $this->ok(Request::METHOD_GET, self::WELCOME)['nbView']);
        $this->fails(Request::METHOD_PATCH, self::TOPICS . '/' . self::UNKNOWN_ID . '/increment', Response::HTTP_NOT_FOUND, ['headers' => ['Content-Type' => self::MERGE_PATCH]]);
    }

    public function testDeleteTopicByAModeratorTakesItsPostsAndUncountsThem(): void
    {
        $this->ok(Request::METHOD_DELETE, self::WELCOME, [], 'user_moder', Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_GET, self::REPLY, Response::HTTP_NOT_FOUND);
        $games = $this->ok(Request::METHOD_GET, self::GAMES);
        self::assertSame(0, $games['nbTopicTotal']);
        self::assertArrayNotHasKey('lastPost', $games);
    }

    public static function provideTopicFailures(): Generator
    {
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['title' => 'Welcome aboard']];
        $move = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['categoryId' => ForumTestDataSeeder::MISC_ID]];

        yield 'Get unknown' => [Request::METHOD_GET, self::TOPICS . '/' . self::UNKNOWN_ID, [], null, Response::HTTP_NOT_FOUND];
        yield 'Patch by another member' => [Request::METHOD_PATCH, self::WELCOME, $patch, 'user_member_1', Response::HTTP_FORBIDDEN];
        yield 'Patch by a visitor' => [Request::METHOD_PATCH, self::WELCOME, $patch, null, Response::HTTP_UNAUTHORIZED];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::TOPICS . '/' . self::UNKNOWN_ID, $patch, 'user_moder', Response::HTTP_NOT_FOUND];
        yield 'Patch with an empty title' => [Request::METHOD_PATCH, self::WELCOME, ['json' => ['title' => '']] + $patch, 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Move unknown' => [Request::METHOD_PATCH, self::TOPICS . '/' . self::UNKNOWN_ID . '/move', $move, 'user_moder', Response::HTTP_NOT_FOUND];
        yield 'Move by a visitor' => [Request::METHOD_PATCH, self::WELCOME . '/move', $move, null, Response::HTTP_UNAUTHORIZED];
        yield 'Move nowhere' => [Request::METHOD_PATCH, self::WELCOME . '/move', ['json' => []] + $move, 'user_moder', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Delete unknown' => [Request::METHOD_DELETE, self::TOPICS . '/' . self::UNKNOWN_ID, [], 'user_moder', Response::HTTP_NOT_FOUND];
        yield 'Delete by a visitor' => [Request::METHOD_DELETE, self::WELCOME, [], null, Response::HTTP_UNAUTHORIZED];
        yield 'Moderate by a visitor' => [Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => 'close', 'topics' => [ForumTestDataSeeder::WELCOME_ID]]], null, Response::HTTP_UNAUTHORIZED];
        yield 'Move by a member' => [Request::METHOD_PATCH, self::WELCOME . '/move', $move, 'user_member', Response::HTTP_FORBIDDEN];
        yield 'Move to an unknown category' => [Request::METHOD_PATCH, self::WELCOME . '/move', ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['categoryId' => self::UNKNOWN_ID]], 'user_moder', Response::HTTP_NOT_FOUND];
        yield 'Delete by its author' => [Request::METHOD_DELETE, self::WELCOME, [], 'user_member', Response::HTTP_FORBIDDEN];
        yield 'Moderate by a member' => [Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => 'close', 'topics' => [ForumTestDataSeeder::WELCOME_ID]]], 'user_member', Response::HTTP_FORBIDDEN];
        yield 'Moderate with an unknown action' => [Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => 'lock', 'topics' => [ForumTestDataSeeder::WELCOME_ID]]], 'user_moder', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Moderate without topics' => [Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => 'close', 'topics' => []]], 'user_moder', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Moderate an unknown topic' => [Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => 'close', 'topics' => [ForumTestDataSeeder::WELCOME_ID, self::UNKNOWN_ID]]], 'user_moder', Response::HTTP_NOT_FOUND];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideTopicFailures')]
    public function testTopicFailures(string $method, string $url, array $options, ?string $username, int $code): void
    {
        $this->fails($method, $url, $code, $options, $username);
    }

    // ------------------------------------------------------------------ messages

    public function testColPostListsThePostsOfATopicWithTheirAuthors(): void
    {
        $posts = $this->ok(Request::METHOD_GET, self::POSTS, ['query' => ['topic' => ForumTestDataSeeder::WELCOME_ID]]);

        self::assertSame([ForumTestDataSeeder::WELCOME_POST_ID, ForumTestDataSeeder::REPLY_ID], array_column($posts, 'id'));
        self::assertSame([true, false], array_column($posts, 'initial'));
        self::assertSame('member', $posts[0]['member']['username'] ?? null);
        self::assertSame($this->userIdOf('user_member_1'), $posts[1]['member']['userAccountId'] ?? null);
        self::assertNull($posts[1]['member']['username'] ?? null, 'a member not yet provisioned stays an author');

        $this->fails(Request::METHOD_GET, self::POSTS, Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'topic: This value should not be blank.');
        $this->fails(Request::METHOD_GET, self::POSTS . '?topic=nope', Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'topic: This value is not a valid UUID.');
        $this->fails(Request::METHOD_GET, self::POSTS, Response::HTTP_NOT_FOUND, ['query' => ['topic' => self::UNKNOWN_ID]]);
    }

    public function testColPostIsPaginatedOldestFirst(): void
    {
        foreach ([1 => [ForumTestDataSeeder::WELCOME_POST_ID], 2 => [ForumTestDataSeeder::REPLY_ID], 3 => []] as $page => $expected) {
            $response = $this->request(Request::METHOD_GET, self::POSTS, ['query' => ['topic' => strtoupper(ForumTestDataSeeder::WELCOME_ID), 'itemsPerPage' => '1', 'page' => (string) $page, 'order' => ['createdAt' => 'desc']]]);

            self::assertNotNull($response);
            self::assertSame($expected, array_column($response->toArray(), 'id'));
            self::assertSame(['2', '2'], [$response->getHeaders()['x-total-count'][0], $response->getHeaders()['x-total-pages'][0]]);
        }
    }

    public static function provideAcceptedReplies(): Generator
    {
        yield 'Shortest' => ['abcde'];
        yield 'Longest, with accents' => [str_repeat('é', 1000)];
        yield 'Several lines, markup and emoji' => ["One\r\n\t<b>two</b> 👋"];
    }

    #[DataProvider('provideAcceptedReplies')]
    public function testPostReplyKeepsTheTextAsWritten(string $content): void
    {
        $reply = $this->ok(Request::METHOD_POST, self::POSTS, ['json' => [
            'topicId' => ForumTestDataSeeder::WELCOME_ID,
            'content' => $content,
            'initial' => true,
            'authorId' => $this->userIdOf('user_admin'),
        ]], 'user_member', Response::HTTP_CREATED);

        self::assertSame([$content, false, $this->userIdOf('user_member')], [$reply['content'], $reply['initial'], $reply['member']['userAccountId'] ?? null]);
        self::assertSame($content, $this->ok(Request::METHOD_GET, self::POSTS . '/' . $reply['id'])['content']);
    }

    public function testTheSpacesAroundAPostAreRemoved(): void
    {
        $content = str_repeat('é', 1000);

        $reply = $this->ok(Request::METHOD_POST, self::POSTS, ['json' => ['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => " {$content}\n"]], 'user_member', Response::HTTP_CREATED);
        self::assertSame($content, $reply['content']);
        self::assertSame($content, $this->patch(self::REPLY, ['content' => " {$content}\n"], 'user_member_1')['content']);
    }

    /**
     * Le message ne change ni de sujet, ni d'auteur, ni de date de création, même corrigé par un modérateur.
     */
    public function testPatchPostChangesItsContentOnly(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::REPLY);
        self::assertSame($before, $this->patch(self::REPLY, ['content' => 'Thanks for the welcome.'], 'user_member_1'), 'The same content changes nothing.');

        $after = $this->patch(self::REPLY, ['content' => ' Moderated. ', 'topicId' => ForumTestDataSeeder::CLOSED_ID], 'user_moder');
        self::assertSame($after, $this->ok(Request::METHOD_GET, self::REPLY));
        self::assertGreaterThan($before['updatedAt'], $after['updatedAt']);
        self::assertSame(['content' => 'Moderated.', 'updatedAt' => $after['updatedAt']] + $before, ['content' => $after['content'], 'updatedAt' => $after['updatedAt']] + $after);
        self::assertSame(ForumTestDataSeeder::REPLY_ID, $this->ok(Request::METHOD_GET, self::WELCOME)['lastPost']['id'] ?? null);
    }

    /**
     * Le dernier message et les compteurs reviennent à ce qui reste.
     */
    public function testDeleteReplyByAModeratorGivesTheLastPostBack(): void
    {
        $this->ok(Request::METHOD_DELETE, self::REPLY, [], 'user_moder', Response::HTTP_NO_CONTENT);

        self::assertSame(ForumTestDataSeeder::WELCOME_POST_ID, $this->ok(Request::METHOD_GET, self::WELCOME)['lastPost']['id'] ?? null);
        $games = $this->ok(Request::METHOD_GET, self::GAMES);
        self::assertSame([1, ForumTestDataSeeder::WELCOME_POST_ID], [$games['nbPostTotal'], $games['lastPost']['id'] ?? null]);
        $this->fails(Request::METHOD_DELETE, self::REPLY, Response::HTTP_NOT_FOUND, [], 'user_moder', 'Post not found.');
    }

    public static function provideInvalidReplies(): Generator
    {
        yield 'Nothing' => [[], "topicId: Cette valeur ne doit pas être vide.\ncontent: Cette valeur ne doit pas être vide."];
        yield 'Invalid topic, too long' => [['topicId' => 'x', 'content' => str_repeat('é', 1001)], "topicId: Cette valeur n'est pas un UUID valide.\ncontent: Le contenu doit contenir au plus 1000 caractères."];
        yield 'Too short without its spaces' => [['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => ' abcd '], 'content: Le contenu doit contenir au moins 5 caractères.'];
        yield 'Content is null' => [['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => null], null, Response::HTTP_BAD_REQUEST];
        yield 'Closed topic' => [['topicId' => ForumTestDataSeeder::CLOSED_ID, 'content' => 'Glad to be here.'], "Ce sujet est fermé : il n'accepte plus de réponse tant qu'il n'est pas rouvert.", Response::HTTP_CONFLICT];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideInvalidReplies')]
    public function testPostReplyRefusalsAreExplained(array $payload, ?string $message, int $code = Response::HTTP_UNPROCESSABLE_ENTITY): void
    {
        $this->fails(Request::METHOD_POST, self::POSTS, $code, ['headers' => ['Accept-Language' => 'fr'], 'json' => $payload], 'user_member', $message);
    }

    public function testPostReplyCountsItEverywhere(): void
    {
        $reply = $this->ok(Request::METHOD_POST, self::POSTS, ['json' => [
            'topicId' => ForumTestDataSeeder::WELCOME_ID,
            'content' => 'Glad to be here.',
        ]], 'user_member', Response::HTTP_CREATED);

        self::assertFalse($reply['initial']);
        self::assertSame(2, $reply['member']['nbPost'] ?? null);

        $topic = $this->ok(Request::METHOD_GET, self::WELCOME);
        self::assertSame(3, $topic['nbPost']);
        self::assertSame($reply['id'], $topic['lastPost']['id'] ?? null);
    }

    public function testTheProfileOfAMemberCountsTheirForumPosts(): void
    {
        $member = self::URL_API . 'community/members/' . $this->userIdOf('user_member');
        self::assertSame(1, $this->ok(Request::METHOD_GET, $member)['nbForumPost'], 'The topic they opened.');

        $this->ok(Request::METHOD_POST, self::POSTS, ['json' => [
            'topicId' => ForumTestDataSeeder::WELCOME_ID,
            'content' => 'Glad to be here.',
        ]], 'user_member', Response::HTTP_CREATED);
        self::assertSame(2, $this->ok(Request::METHOD_GET, self::URL_API . 'community/members/me', [], 'user_member')['nbForumPost']);

        $this->ok(Request::METHOD_DELETE, self::WELCOME, [], 'user_moder', Response::HTTP_NO_CONTENT);
        self::assertSame(0, $this->ok(Request::METHOD_GET, $member)['nbForumPost'], 'A deleted topic uncounts every post of it.');
    }

    public static function provideRepliersToAClosedTopic(): Generator
    {
        yield 'Member' => ['user_member'];
        yield 'Moderator' => ['user_moder'];
        yield 'Administrator' => ['user_admin'];
    }

    #[DataProvider('provideRepliersToAClosedTopic')]
    public function testPostReplyToAClosedTopicIsRefusedForEveryone(string $username): void
    {
        $this->fails(Request::METHOD_POST, self::POSTS, Response::HTTP_CONFLICT, ['json' => [
            'topicId' => ForumTestDataSeeder::CLOSED_ID,
            'content' => 'Glad to be here.',
        ]], $username);
    }

    public function testAReopenedTopicAcceptsRepliesAgain(): void
    {
        $this->ok(Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => 'open', 'topics' => [ForumTestDataSeeder::CLOSED_ID]]], 'user_moder');

        $this->ok(Request::METHOD_POST, self::POSTS, ['json' => [
            'topicId' => ForumTestDataSeeder::CLOSED_ID,
            'content' => 'Glad to be here.',
        ]], 'user_member', Response::HTTP_CREATED);
    }

    public function testPatchAndDeleteReplyByItsAuthor(): void
    {
        $reply = $this->patch(self::REPLY, ['content' => 'Thanks a lot for the welcome.'], 'user_member_1');
        self::assertSame('Thanks a lot for the welcome.', $reply['content']);

        $this->ok(Request::METHOD_DELETE, self::REPLY, [], 'user_member_1', Response::HTTP_NO_CONTENT);
        self::assertSame(1, $this->ok(Request::METHOD_GET, self::WELCOME)['nbPost']);
    }

    public static function providePostFailures(): Generator
    {
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['content' => 'Thanks a lot for the welcome.']];

        yield 'Get unknown' => [Request::METHOD_GET, self::POSTS . '/' . self::UNKNOWN_ID, [], null, Response::HTTP_NOT_FOUND];
        yield 'Reply by a visitor' => [Request::METHOD_POST, self::POSTS, ['json' => ['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => 'Glad to be here.']], null, Response::HTTP_UNAUTHORIZED];
        yield 'Reply too short' => [Request::METHOD_POST, self::POSTS, ['json' => ['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => 'Ok']], 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Reply to an unknown topic' => [Request::METHOD_POST, self::POSTS, ['json' => ['topicId' => self::UNKNOWN_ID, 'content' => 'Glad to be here.']], 'user_member', Response::HTTP_NOT_FOUND];
        yield 'Patch by another member' => [Request::METHOD_PATCH, self::REPLY, $patch, 'user_member', Response::HTTP_FORBIDDEN];
        yield 'Patch by a visitor' => [Request::METHOD_PATCH, self::REPLY, $patch, null, Response::HTTP_UNAUTHORIZED];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::POSTS . '/' . self::UNKNOWN_ID, $patch, 'user_moder', Response::HTTP_NOT_FOUND];
        yield 'Patch with nothing' => [Request::METHOD_PATCH, self::REPLY, ['json' => []] + $patch, 'user_member_1', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Delete by a visitor' => [Request::METHOD_DELETE, self::REPLY, [], null, Response::HTTP_UNAUTHORIZED];
        yield 'Delete the initial post by another member' => [Request::METHOD_DELETE, self::WELCOME_POST, [], 'user_member_1', Response::HTTP_FORBIDDEN];
        yield 'Delete by another member' => [Request::METHOD_DELETE, self::REPLY, [], 'user_member', Response::HTTP_FORBIDDEN];
        yield 'Delete the initial post' => [Request::METHOD_DELETE, self::WELCOME_POST, [], 'user_moder', Response::HTTP_CONFLICT];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('providePostFailures')]
    public function testPostFailures(string $method, string $url, array $options, ?string $username, int $code): void
    {
        $this->fails($method, $url, $code, $options, $username);
    }

    // ------------------------------------------------------------------ compte supprimé

    /**
     * Ce que fera le handler de `identity.user.deleted` : sujets et messages restent, sans auteur,
     * et l'ancien auteur n'a plus de droit dessus.
     */
    public function testADeletedAccountLeavesItsTopicsAndPostsWithoutAuthor(): void
    {
        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $commandBus);
        $commandBus->dispatch(new ForgetForumAuthorCommand($this->userIdOf('user_member')));

        $topic = $this->ok(Request::METHOD_GET, self::WELCOME);
        self::assertArrayNotHasKey('member', $topic);
        self::assertNull($topic['initialPost']['member'], 'inside an array, a null field stays');
        self::assertSame(2, $topic['nbPost']);

        $this->fails(Request::METHOD_PATCH, self::WELCOME, Response::HTTP_FORBIDDEN, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['title' => 'Welcome aboard']], 'user_member');
    }

    /**
     * Son jeton survit quelques minutes à son compte. Un membre pas encore connu ici, lui, écrit.
     */
    public function testADeletedAccountMayNotWriteAnyMore(): void
    {
        $this->getManager()->getConnection()->executeStatement("UPDATE member SET status = 'deleted' WHERE user_account_id = ?", [$this->userIdOf('user_member')]);
        $french = ['headers' => ['Accept-Language' => 'fr']];
        $topic = ['json' => ['categoryId' => ForumTestDataSeeder::PC_ID, 'title' => 'Best games', 'content' => 'What did you play?']];
        $reply = ['json' => ['topicId' => ForumTestDataSeeder::WELCOME_ID, 'content' => 'Glad to be here.']];

        $this->fails(Request::METHOD_POST, self::TOPICS, Response::HTTP_FORBIDDEN, $topic + $french, 'user_member', 'Ce compte a été supprimé.');
        $this->fails(Request::METHOD_POST, self::POSTS, Response::HTTP_FORBIDDEN, $reply + $french, 'user_member', 'Ce compte a été supprimé.');
        self::assertSame([1, 2], [$this->ok(Request::METHOD_GET, self::PC)['nbTopic'], $this->ok(Request::METHOD_GET, self::PC)['nbPost']]);

        $this->ok(Request::METHOD_POST, self::TOPICS, $topic, 'user_member_1', Response::HTTP_CREATED);
        $this->ok(Request::METHOD_POST, self::POSTS, $reply, 'user_member_1', Response::HTTP_CREATED);
    }

    // ------------------------------------------------------------------ outils

    /**
     * @param array<string, mixed> $options
     *
     * @return array<int|string, mixed>
     */
    private function ok(string $method, string $url, array $options = [], ?string $user = null, int $code = Response::HTTP_OK): array
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));

        return Response::HTTP_NO_CONTENT === $code ? [] : $response->toArray(false);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function fails(string $method, string $url, int $code, array $options = [], ?string $user = null, ?string $message = null): void
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame($code, $response->getStatusCode(), $response->getContent(false));

        if (null !== $message) {
            self::assertSame($message, $response->toArray(false)['detail'] ?? null);
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function moderate(string $action, string ...$topics): array
    {
        return $this->ok(Request::METHOD_POST, self::TOPICS . '/moderate', ['json' => ['action' => $action, 'topics' => $topics]], 'user_moder');
    }

    /**
     * Les racines par rang, chacune avec les noms de ses sous-catégories.
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, list<string>>
     */
    private function layout(array $query = []): array
    {
        $roots = $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query]);

        return array_combine(array_column($roots, 'name'), array_map(static fn (array $root): array => array_column($root['children'], 'name'), $roots));
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<int|string, mixed>
     */
    private function patch(string $url, array $payload, string $username): array
    {
        return $this->ok(Request::METHOD_PATCH, $url, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], $username);
    }

    /**
     * @return array<string, string>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }
}
