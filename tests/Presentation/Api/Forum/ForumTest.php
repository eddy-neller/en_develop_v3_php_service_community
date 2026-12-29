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

    public function testGetCategoryShowsItsSubcategories(): void
    {
        $games = $this->ok(Request::METHOD_GET, self::GAMES);

        self::assertSame('games', $games['slug']);
        self::assertSame(1, $games['position']);
        self::assertSame([ForumTestDataSeeder::PC_ID], array_column($games['children'], 'id'));

        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND);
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
        yield 'Too short name' => ['user_admin', ['name' => 'R'], Response::HTTP_UNPROCESSABLE_ENTITY, 'The name must be at least 2 characters long.'];
        yield 'Name without a letter or a digit' => ['user_admin', ['name' => '!!!'], Response::HTTP_UNPROCESSABLE_ENTITY, 'The title or name must contain at least one letter or digit.'];
        yield 'Zero rank' => ['user_admin', ['name' => 'Retro', 'position' => 0], Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Sibling name' => ['user_admin', ['name' => 'Misc'], Response::HTTP_CONFLICT, null];
        yield 'Empty parent' => ['user_admin', ['name' => 'Retro', 'parentId' => ''], Response::HTTP_UNPROCESSABLE_ENTITY, 'parentId: This value should not be blank.'];
        yield 'Parent of an unused UUID version' => ['user_admin', ['name' => 'Retro', 'parentId' => '01890a5d-ac96-774b-bcce-b302099a8057'], Response::HTTP_UNPROCESSABLE_ENTITY, 'parentId: This value is not a valid UUID.'];
        yield 'Third level' => ['user_admin', ['name' => 'Retro', 'parentId' => ForumTestDataSeeder::PC_ID], Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Unknown parent' => ['user_admin', ['name' => 'Retro', 'parentId' => self::UNKNOWN_ID], Response::HTTP_NOT_FOUND, null];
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
            self::assertStringContainsString($message, $response->getContent(false));
        }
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
