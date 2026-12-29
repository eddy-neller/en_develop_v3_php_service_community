<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\News;

use App\Application\News\Port\ArticleRepositoryInterface;
use App\Application\News\Port\CommentRepositoryInterface;
use App\Application\News\UseCase\Command\ForgetArticleAuthor\ForgetArticleAuthorCommand;
use App\Application\News\UseCase\Command\ForgetCommentAuthor\ForgetCommentAuthorCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemoryArticleImageStorage;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrat de `/api/news/articles` et `/api/news/comments` de l'API en_develop_v2, aux écarts près
 * que décrivent `ArticleResource` et `CommentResource`. Jeu de données : `NewsTestDataSeeder`.
 *
 * `user_moder` a écrit l'ancre et un article en attente, `user_moder_1` est un autre modérateur.
 * `user_member` a commenté l'ancre, `user_member_1` aussi.
 */
final class NewsTest extends BaseTest
{
    private const string ARTICLES = self::URL_API . 'community/news/articles';

    private const string COMMENTS = self::URL_API . 'community/news/comments';

    private const string ANCHOR = self::ARTICLES . '/' . NewsTestDataSeeder::ANCHOR_ID;

    private const string PENDING = self::ARTICLES . '/' . NewsTestDataSeeder::PENDING_ID;

    private const string MEMBER_COMMENT = self::COMMENTS . '/' . NewsTestDataSeeder::MEMBER_COMMENT_ID;

    private const string UNKNOWN_ID = '550e8400-e29b-41d4-a716-446655440099';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array PUBLISHED = ['Site launch', 'Summer sale'];

    /** PNG 1x1, valide pour `getimagesize()`. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/wcAAwAB/8z9R5UAAAAASUVORK5CYII=';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemoryArticleImageStorage::reset();

        parent::setUp();
    }

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $articles = $container->get(ArticleRepositoryInterface::class);
        $comments = $container->get(CommentRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (
            !$articles instanceof ArticleRepositoryInterface
            || !$comments instanceof CommentRepositoryInterface
            || !$transactional instanceof TransactionalInterface
        ) {
            throw new RuntimeException('News test data services not found.');
        }

        $userIds = [];
        foreach (['user_admin', 'user_moder', 'user_member', 'user_member_1'] as $username) {
            $userIds[$username] = $this->userIdOf($username);
        }

        new NewsTestDataSeeder($articles, $comments, $transactional, $this->getManager()->getConnection())->seed($userIds);
        $this->getManager()->clear();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------ articles, lecture

    public static function provideReaders(): Generator
    {
        yield 'Visitor' => [null, [], self::PUBLISHED];
        yield 'Visitor asking for pending ones' => [null, ['published' => 'false'], []];
        yield 'Member' => ['user_member', [], self::PUBLISHED];
        yield 'Another moderator' => ['user_moder_1', [], self::PUBLISHED];
        yield 'Author' => ['user_moder', [], ['Winter sale', ...self::PUBLISHED]];
        yield 'Author asking for pending ones' => ['user_moder', ['published' => 'false'], ['Winter sale']];
        yield 'Administrator' => ['user_admin', [], ['Winter sale', ...self::PUBLISHED, 'Orphan news']];
        yield 'Visitor searching in English' => [null, ['q' => 'LAUNCH'], ['Site launch']];
        yield 'Visitor searching in French' => [null, ['q' => 'lancement'], ['Site launch']];
        yield 'Visitor searching in the content' => [null, ['q' => 'EST EN LIGNE'], ['Site launch']];
        yield 'Visitor searching for an author' => [null, ['q' => 'Moder'], ['Site launch']];
        yield 'Author searching for himself' => ['user_moder', ['q' => 'moder'], ['Winter sale', 'Site launch']];
        yield 'Visitor searching for a pending one' => [null, ['q' => 'winter'], []];
        yield 'Administrator searching for a pending one' => ['user_admin', ['q' => 'winter'], ['Winter sale']];
        yield 'Administrator asking for published ones' => ['user_admin', ['published' => 'true'], self::PUBLISHED];
        yield 'Administrator sending an empty publication' => ['user_admin', ['published' => ''], ['Winter sale', ...self::PUBLISHED, 'Orphan news']];
        yield 'Visitor sending an empty publication' => [null, ['published' => ''], self::PUBLISHED];
    }

    /**
     * Les plus récents d'abord. Le total suit ce que le lecteur voit : il ne trahit pas les articles
     * en attente.
     *
     * @param array<string, string> $query
     * @param list<string>          $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testColArticleShowsEachReaderWhatHeMaySee(?string $username, array $query, array $expectedTitles): void
    {
        $response = $this->request(Request::METHOD_GET, self::ARTICLES, ['query' => $query] + $this->as($username));

        self::assertNotNull($response);
        self::assertSame($expectedTitles, array_column($response->toArray(), 'title'));
        self::assertSame((string) count($expectedTitles), $response->getHeaders()['x-total-count'][0]);
    }

    public function testColArticleShowsTheAuthorTheCountAndTheImageButNotTheContent(): void
    {
        $items = $this->ok(Request::METHOD_GET, self::ARTICLES, ['headers' => ['Accept-Language' => 'fr']]);

        self::assertSame('Lancement du site', $items[0]['title']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_moder'), 'username' => 'moder'], $items[0]['member']);
        self::assertSame(2, $items[0]['nbComment']);
        self::assertSame('/uploads/images/community/news/' . NewsTestDataSeeder::ANCHOR_IMAGE, $items[0]['imageUrl']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_admin'), 'username' => null], $items[1]['member'], 'Un auteur pas encore connu ici garde son identifiant.');

        foreach (['content', 'published', 'translations', 'updatedAt'] as $reserved) {
            self::assertArrayNotHasKey($reserved, $items[0]);
        }
    }

    public function testColArticleCanBeSortedByTitle(): void
    {
        $items = $this->ok(Request::METHOD_GET, self::ARTICLES, ['query' => ['order' => ['title' => 'asc']]]);

        self::assertSame(['Site launch', 'Summer sale'], array_column($items, 'title'));
    }

    public static function provideLocales(): Generator
    {
        yield 'English by default' => [[], 'Site launch', 'The site is online.'];
        yield 'French' => [['Accept-Language' => 'fr-FR,fr;q=0.9'], 'Lancement du site', 'Le site est en ligne.'];
        yield 'Unsupported language' => [['Accept-Language' => 'de'], 'Site launch', 'The site is online.'];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('provideLocales')]
    public function testGetArticleInTheRequestedLanguage(array $headers, string $title, string $content): void
    {
        $article = $this->ok(Request::METHOD_GET, self::ANCHOR, ['headers' => $headers]);

        self::assertSame([$title, $content], [$article['title'], $article['content']]);
        self::assertSame('site-launch', $article['slug']);
        self::assertArrayHasKey('updatedAt', $article);
        self::assertArrayNotHasKey('published', $article);
        self::assertArrayNotHasKey('translations', $article);
    }

    public static function provideEditorsOfThePendingArticle(): Generator
    {
        yield 'Its author' => ['user_moder'];
        yield 'The administrator' => ['user_admin'];
    }

    #[DataProvider('provideEditorsOfThePendingArticle')]
    public function testGetPendingArticleAsItsEditorShowsItsStateAndTranslations(string $username): void
    {
        $article = $this->ok(Request::METHOD_GET, self::PENDING, [], $username);

        self::assertFalse($article['published']);
        self::assertSame(['title' => ['en' => 'Winter sale'], 'content' => ['en' => 'Content of Winter sale']], $article['translations']);
    }

    public static function provideStrangersToThePendingArticle(): Generator
    {
        yield 'Visitor' => [null];
        yield 'Member' => ['user_member'];
        yield 'Another moderator' => ['user_moder_1'];
    }

    #[DataProvider('provideStrangersToThePendingArticle')]
    public function testGetPendingArticleDoesNotExistForTheOthers(?string $username): void
    {
        $this->fails(Request::METHOD_GET, self::PENDING, Response::HTTP_NOT_FOUND, [], $username);
    }

    // ------------------------------------------------------------------ articles, écriture

    public function testPostArticleAsAModeratorIsPendingAndWrittenByHim(): void
    {
        $article = $this->ok(Request::METHOD_POST, self::ARTICLES, ['json' => [
            'title' => ['en' => 'Spring sale', 'fr' => 'Soldes de printemps'],
            'content' => ['en' => 'Everything must go.'],
        ]], 'user_moder_1', Response::HTTP_CREATED);

        self::assertSame('Spring sale', $article['title']);
        self::assertSame('spring-sale', $article['slug']);
        self::assertFalse($article['published']);
        self::assertSame(0, $article['nbComment']);
        self::assertSame($this->userIdOf('user_moder_1'), $article['member']['userAccountId'] ?? null);

        $this->fails(Request::METHOD_GET, self::ARTICLES . '/' . $article['id'], Response::HTTP_NOT_FOUND);
    }

    public static function providePostArticleFailures(): Generator
    {
        $valid = ['title' => ['en' => 'Spring sale'], 'content' => ['en' => 'Everything must go.']];

        yield 'Anonymous' => [null, $valid, Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => ['user_member', $valid, Response::HTTP_FORBIDDEN, null];
        yield 'Content too short' => ['user_moder', ['content' => ['en' => 'A']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]'];
        yield 'Content too long' => ['user_moder', ['content' => ['en' => str_repeat('a', 5001)]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]'];
        yield 'Title is a number' => ['user_moder', ['title' => ['en' => 12]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value should be of type string.'];
        yield 'Content is a number' => ['user_moder', ['content' => ['en' => 12]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: This value should be of type string.'];
        yield 'English missing' => ['user_moder', ['title' => ['fr' => 'Soldes']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]'];
        yield 'Unknown language' => ['user_moder', ['title' => ['en' => 'Spring sale', 'de' => 'Frühling']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[de]'];
        yield 'Title already used' => ['user_moder', ['title' => ['en' => 'Summer sale']] + $valid, Response::HTTP_CONFLICT, 'An article already has this title.'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('providePostArticleFailures')]
    public function testPostArticleFailures(?string $username, array $payload, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_POST, self::ARTICLES, $code, ['json' => $payload], $username, $message);
    }

    public function testPatchArticleByItsAuthorRevisesItWithoutPublishingIt(): void
    {
        $article = $this->patch(self::PENDING, ['title' => ['en' => 'Winter clearance'], 'content' => ['en' => 'Last days.']], 'user_moder');

        self::assertSame(['Winter clearance', 'winter-clearance', 'Last days.'], [$article['title'], $article['slug'], $article['content']]);
        self::assertFalse($article['published']);
    }

    public function testPatchArticleByTheAdministratorPublishesItOnceIllustrated(): void
    {
        $this->uploadImage('user_moder', self::PENDING);

        self::assertTrue($this->patch(self::PENDING, ['published' => true], 'user_admin')['published']);

        self::assertSame(['Winter sale', ...self::PUBLISHED], array_column($this->ok(Request::METHOD_GET, self::ARTICLES), 'title'));
    }

    public static function providePatchArticleFailures(): Generator
    {
        yield 'Its author publishing' => [self::ANCHOR, ['published' => false], 'user_moder', Response::HTTP_FORBIDDEN, 'Only the administrator can publish or unpublish an article.'];
        yield 'Another moderator' => [self::ANCHOR, ['content' => ['en' => 'Hijacked.']], 'user_moder_1', Response::HTTP_FORBIDDEN, 'Only the administrator or the moderator who wrote this article can change it.'];
        yield 'Member' => [self::ANCHOR, ['content' => ['en' => 'Hijacked.']], 'user_member', Response::HTTP_FORBIDDEN, null];
        yield 'Title of another article' => [self::ANCHOR, ['title' => ['en' => 'Summer sale']], 'user_admin', Response::HTTP_CONFLICT, 'An article already has this title.'];
        yield 'Title too short' => [self::ANCHOR, ['title' => ['en' => 'A']], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]'];
        yield 'Title is a number' => [self::ANCHOR, ['title' => ['en' => 12]], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value should be of type string.'];
        yield 'Content is a number' => [self::ANCHOR, ['content' => ['en' => 12]], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: This value should be of type string.'];
        yield 'Without image' => [self::PENDING, ['published' => true], 'user_admin', Response::HTTP_CONFLICT, 'An article cannot be published without an image.'];
        yield 'Unknown article' => [self::ARTICLES . '/' . self::UNKNOWN_ID, ['published' => true], 'user_admin', Response::HTTP_NOT_FOUND, null];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('providePatchArticleFailures')]
    public function testPatchArticleFailures(string $url, array $payload, string $username, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], $username, $message);
    }

    public function testDeleteArticleByItsAuthorTakesItsCommentsAndItsImage(): void
    {
        $imageUrl = $this->uploadImage('user_moder')['imageUrl'] ?? null;
        self::assertIsString($imageUrl);

        $this->ok(Request::METHOD_DELETE, self::ANCHOR, [], 'user_moder', Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemoryArticleImageStorage::has(basename($imageUrl)));
        $this->fails(Request::METHOD_GET, self::ANCHOR, Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::MEMBER_COMMENT, Response::HTTP_NOT_FOUND, [], 'user_admin');
    }

    public static function provideDeleteArticleFailures(): Generator
    {
        yield 'Anonymous' => [self::ANCHOR, null, Response::HTTP_UNAUTHORIZED];
        yield 'Member' => [self::ANCHOR, 'user_member', Response::HTTP_FORBIDDEN];
        yield 'Another moderator' => [self::ANCHOR, 'user_moder_1', Response::HTTP_FORBIDDEN];
        yield 'Unknown article' => [self::ARTICLES . '/' . self::UNKNOWN_ID, 'user_admin', Response::HTTP_NOT_FOUND];
        yield 'Invalid id' => [self::ARTICLES . '/invalid-uuid', 'user_admin', Response::HTTP_NOT_FOUND];
    }

    #[DataProvider('provideDeleteArticleFailures')]
    public function testDeleteArticleFailures(string $url, ?string $username, int $code): void
    {
        $this->fails(Request::METHOD_DELETE, $url, $code, [], $username);
    }

    public function testPostImageByItsAuthorReplacesThePreviousOne(): void
    {
        $first = $this->uploadImage('user_moder')['imageUrl'] ?? null;
        $second = $this->uploadImage('user_admin')['imageUrl'] ?? null;

        self::assertIsString($first);
        self::assertIsString($second);
        self::assertMatchesRegularExpression('#^/uploads/images/community/news/[a-z0-9]{32}\.png$#', $second);
        self::assertFalse(InMemoryArticleImageStorage::has(basename($first)));
        self::assertTrue(InMemoryArticleImageStorage::has(basename($second)));
    }

    /**
     * Le droit est refusé après le dépôt : rien ne doit rester dans le bucket.
     */
    public function testPostImageByAnotherModeratorIsDeniedAndLeavesNothing(): void
    {
        $this->fails(Request::METHOD_POST, self::ANCHOR . '/image', Response::HTTP_FORBIDDEN, $this->imageUpload(base64_decode(self::PNG, true)), 'user_moder_1');

        self::assertSame([], InMemoryArticleImageStorage::stored());
        self::assertSame('/uploads/images/community/news/' . NewsTestDataSeeder::ANCHOR_IMAGE, $this->ok(Request::METHOD_GET, self::ANCHOR)['imageUrl']);
    }

    public function testPostImageRejectsAFileThatIsNotAnImage(): void
    {
        $this->fails(Request::METHOD_POST, self::ANCHOR . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, $this->imageUpload('not an image'), 'user_moder');
    }

    // ------------------------------------------------------------------ commentaires

    public function testColCommentListsTheCommentsOfAnArticleOldestFirstWithTheirAuthors(): void
    {
        $comments = $this->ok(Request::METHOD_GET, self::COMMENTS, ['query' => ['article' => NewsTestDataSeeder::ANCHOR_ID]]);

        self::assertSame(['Great article!', 'Nice reading.'], array_column($comments, 'content'));
        self::assertSame(NewsTestDataSeeder::ANCHOR_ID, $comments[0]['articleId']);
        self::assertSame([
            'userAccountId' => $this->userIdOf('user_member'),
            'username' => 'member',
            'quote' => 'Carpe diem',
            'signature' => 'Member signature',
            'userbarUrl' => '/uploads/images/community/userbar/' . NewsTestDataSeeder::USERBAR,
        ], $comments[0]['member']);
        self::assertSame($this->userIdOf('user_member_1'), $comments[1]['member']['userAccountId'] ?? null);
        self::assertNull($comments[1]['member']['username'] ?? null);
    }

    public static function provideColCommentFailures(): Generator
    {
        yield 'Without article' => [[], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value should not be blank.'];
        yield 'Empty article' => [['article' => ''], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value should not be blank.'];
        yield 'Invalid article' => [['article' => 'invalid-uuid'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value is not a valid UUID.'];
        yield 'Unknown article' => [['article' => self::UNKNOWN_ID], null, Response::HTTP_NOT_FOUND];
        yield 'Pending article, as a visitor' => [['article' => NewsTestDataSeeder::PENDING_ID], null, Response::HTTP_NOT_FOUND];
        yield 'Pending article, as another moderator' => [['article' => NewsTestDataSeeder::PENDING_ID], 'user_moder_1', Response::HTTP_NOT_FOUND];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('provideColCommentFailures')]
    public function testColCommentFailures(array $query, ?string $username, int $code, ?string $message = null): void
    {
        $this->fails(Request::METHOD_GET, self::COMMENTS, $code, ['query' => $query], $username, $message);
    }

    public function testColCommentUnderAPendingArticleIsReadByItsAuthor(): void
    {
        self::assertSame([], $this->ok(Request::METHOD_GET, self::COMMENTS, ['query' => ['article' => NewsTestDataSeeder::PENDING_ID]], 'user_moder'));
    }

    /**
     * Le compteur est relu après l'écriture : le cache des actualités a été purgé.
     */
    public function testPostCommentAsAMemberCountsItOnItsArticle(): void
    {
        self::assertSame(2, $this->ok(Request::METHOD_GET, self::ANCHOR)['nbComment']);

        $comment = $this->ok(Request::METHOD_POST, self::COMMENTS, ['json' => [
            'articleId' => NewsTestDataSeeder::ANCHOR_ID,
            'content' => '  Thanks for the news.  ',
        ]], 'user_member', Response::HTTP_CREATED);

        self::assertSame('Thanks for the news.', $comment['content']);
        self::assertSame('member', $comment['member']['username'] ?? null);
        self::assertSame(3, $this->ok(Request::METHOD_GET, self::ANCHOR)['nbComment']);
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::COMMENTS, ['query' => ['article' => NewsTestDataSeeder::ANCHOR_ID]]));
    }

    public static function providePostCommentFailures(): Generator
    {
        yield 'Anonymous' => [null, NewsTestDataSeeder::ANCHOR_ID, 'Great article!', Response::HTTP_UNAUTHORIZED];
        yield 'Pending article, even by its author' => ['user_moder', NewsTestDataSeeder::PENDING_ID, 'Great article!', Response::HTTP_NOT_FOUND];
        yield 'Unknown article' => ['user_member', self::UNKNOWN_ID, 'Great article!', Response::HTTP_NOT_FOUND];
        yield 'Invalid article' => ['user_member', 'invalid-uuid', 'Great article!', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Too short' => ['user_member', NewsTestDataSeeder::ANCHOR_ID, 'Ok', Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Too long' => ['user_member', NewsTestDataSeeder::ANCHOR_ID, str_repeat('a', 1001), Response::HTTP_UNPROCESSABLE_ENTITY];
    }

    #[DataProvider('providePostCommentFailures')]
    public function testPostCommentFailures(?string $username, string $articleId, string $content, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::COMMENTS, $code, ['json' => ['articleId' => $articleId, 'content' => $content]], $username);
    }

    public static function provideCommentEditors(): Generator
    {
        yield 'Its author' => ['user_member'];
        yield 'A moderator' => ['user_moder'];
        yield 'The administrator' => ['user_admin'];
    }

    #[DataProvider('provideCommentEditors')]
    public function testGetAndPatchCommentByItsAuthorOrAModerator(string $username): void
    {
        self::assertSame('Great article!', $this->ok(Request::METHOD_GET, self::MEMBER_COMMENT, [], $username)['content']);

        $comment = $this->ok(Request::METHOD_PATCH, self::MEMBER_COMMENT, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['content' => 'Edited comment.'],
        ], $username);

        self::assertSame('Edited comment.', $comment['content']);
    }

    #[DataProvider('provideCommentEditors')]
    public function testDeleteCommentByItsAuthorOrAModeratorUncountsIt(string $username): void
    {
        $this->ok(Request::METHOD_DELETE, self::MEMBER_COMMENT, [], $username, Response::HTTP_NO_CONTENT);

        self::assertSame(1, $this->ok(Request::METHOD_GET, self::ANCHOR)['nbComment']);
        $this->fails(Request::METHOD_GET, self::MEMBER_COMMENT, Response::HTTP_NOT_FOUND, [], 'user_admin');
    }

    public static function provideCommentFailures(): Generator
    {
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['content' => 'Hijacked comment.']];
        $denied = 'Only a moderator or the author of this comment can change it.';

        yield 'Get, anonymous' => [Request::METHOD_GET, self::MEMBER_COMMENT, [], null, Response::HTTP_UNAUTHORIZED, null];
        yield 'Get, another member' => [Request::METHOD_GET, self::MEMBER_COMMENT, [], 'user_member_1', Response::HTTP_FORBIDDEN, $denied];
        yield 'Patch, another member' => [Request::METHOD_PATCH, self::MEMBER_COMMENT, $patch, 'user_member_1', Response::HTTP_FORBIDDEN, $denied];
        yield 'Patch, too short' => [Request::METHOD_PATCH, self::MEMBER_COMMENT, ['json' => ['content' => 'Ok']] + $patch, 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Delete, anonymous' => [Request::METHOD_DELETE, self::MEMBER_COMMENT, [], null, Response::HTTP_UNAUTHORIZED, null];
        yield 'Delete, another member' => [Request::METHOD_DELETE, self::MEMBER_COMMENT, [], 'user_member_1', Response::HTTP_FORBIDDEN, $denied];
        yield 'Get, unknown' => [Request::METHOD_GET, self::COMMENTS . '/' . self::UNKNOWN_ID, [], 'user_admin', Response::HTTP_NOT_FOUND, null];
        yield 'Delete, unknown' => [Request::METHOD_DELETE, self::COMMENTS . '/' . self::UNKNOWN_ID, [], 'user_admin', Response::HTTP_NOT_FOUND, null];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideCommentFailures')]
    public function testCommentFailures(string $method, string $url, array $options, ?string $username, int $code, ?string $message): void
    {
        $this->fails($method, $url, $code, $options, $username, $message);
    }

    // ------------------------------------------------------------------ compte supprimé

    /**
     * Ce que font les handlers de `identity.user.deleted` : les contenus restent, sans auteur, et
     * l'ancien auteur n'a plus de droit dessus.
     */
    public function testADeletedAccountLeavesItsArticlesAndCommentsWithoutAuthor(): void
    {
        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $commandBus);
        $commandBus->dispatch(new ForgetArticleAuthorCommand($this->userIdOf('user_moder')));
        $commandBus->dispatch(new ForgetCommentAuthorCommand($this->userIdOf('user_member')));

        $article = $this->ok(Request::METHOD_GET, self::ANCHOR);
        self::assertArrayNotHasKey('member', $article);
        self::assertSame(2, $article['nbComment']);

        $comments = $this->ok(Request::METHOD_GET, self::COMMENTS, ['query' => ['article' => NewsTestDataSeeder::ANCHOR_ID]]);
        self::assertSame(['Great article!', 'Nice reading.'], array_column($comments, 'content'));
        self::assertArrayNotHasKey('member', $comments[0]);
        self::assertSame($this->userIdOf('user_member_1'), $comments[1]['member']['userAccountId'] ?? null);

        $this->fails(Request::METHOD_GET, self::PENDING, Response::HTTP_NOT_FOUND, [], 'user_moder');
        $this->fails(Request::METHOD_DELETE, self::MEMBER_COMMENT, Response::HTTP_FORBIDDEN, [], 'user_member');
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

    /**
     * @return array<int|string, mixed>
     */
    private function uploadImage(string $username, string $article = self::ANCHOR): array
    {
        return $this->ok(Request::METHOD_POST, $article . '/image', $this->imageUpload(base64_decode(self::PNG, true)), $username);
    }

    /**
     * @return array<string, mixed>
     */
    private function imageUpload(string $contents): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['imageFile' => new UploadedFile($this->tempFile($contents), 'article.png', 'image/png', null, true)]],
        ];
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'news-api-');
        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }
}
