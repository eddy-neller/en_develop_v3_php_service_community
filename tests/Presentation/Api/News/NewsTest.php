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
        yield 'Unreadable publication' => [null, ['published' => 'abc'], self::PUBLISHED];
        yield 'Searching without accents nor spaces around' => [null, ['q' => ' läunch '], ['Site launch']];
        yield 'Blank search' => [null, ['q' => '  '], self::PUBLISHED];
        yield 'Unreadable search' => [null, ['q' => "\xFF"], self::PUBLISHED];
        yield 'Percent searched as it is' => [null, ['q' => '%'], []];
        yield 'Underscore searched as it is' => [null, ['q' => '_'], []];
        yield 'Unknown page' => [null, ['page' => '2'], [], 2];
        yield 'Unreadable page' => [null, ['page' => 'abc'], self::PUBLISHED];
        yield 'Second page' => [null, ['itemsPerPage' => '1', 'page' => '2'], ['Summer sale'], 2];
    }

    /**
     * Les plus récents d'abord. Le total suit ce que le lecteur voit : il ne trahit pas les articles
     * en attente.
     *
     * @param array<string, string> $query
     * @param list<string>          $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testColArticleShowsEachReaderWhatHeMaySee(?string $username, array $query, array $expectedTitles, ?int $total = null): void
    {
        $response = $this->request(Request::METHOD_GET, self::ARTICLES, ['query' => $query] + $this->as($username));

        self::assertNotNull($response);
        self::assertSame($expectedTitles, array_column($response->toArray(), 'title'));
        self::assertSame((string) ($total ?? count($expectedTitles)), $response->getHeaders()['x-total-count'][0]);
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

    public static function provideOrders(): Generator
    {
        $newestFirst = ['Winter sale', 'Site launch', 'Summer sale', 'Orphan news'];

        yield 'Title' => [['title' => 'asc'], ['Orphan news', 'Site launch', 'Summer sale', 'Winter sale']];
        yield 'Title, last first' => [['title' => 'DESC'], ['Winter sale', 'Summer sale', 'Site launch', 'Orphan news']];
        yield 'Creation' => [['createdAt' => 'asc'], array_reverse($newestFirst)];
        yield 'Comments, then title' => [['nbComment' => 'desc', 'title' => 'asc'], ['Site launch', 'Orphan news', 'Summer sale', 'Winter sale']];
        yield 'Pending ones, then title' => [['published' => 'asc', 'title' => 'desc'], ['Winter sale', 'Orphan news', 'Summer sale', 'Site launch']];
        yield 'Unknown field' => [['content' => 'asc'], $newestFirst];
        yield 'Unknown direction' => [['title' => 'up'], $newestFirst];
        yield 'Not a list' => ['title', $newestFirst];
    }

    /**
     * @param array<string, string>|string $order
     * @param list<string>                 $expectedTitles
     */
    #[DataProvider('provideOrders')]
    public function testColArticleCanBeSorted(array|string $order, array $expectedTitles): void
    {
        $items = $this->ok(Request::METHOD_GET, self::ARTICLES, ['query' => ['order' => $order]], 'user_admin');

        self::assertSame($expectedTitles, array_column($items, 'title'));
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

    /**
     * Ni ses articles en attente ni les champs réservés : un autre modérateur lit comme un visiteur.
     */
    public function testGetArticleShowsTheReservedFieldsToItsEditorsOnly(): void
    {
        foreach (['user_member', 'user_moder_1'] as $reader) {
            self::assertArrayNotHasKey('translations', $this->ok(Request::METHOD_GET, self::ANCHOR, [], $reader));
        }

        foreach (['user_moder', 'user_admin'] as $editor) {
            $article = $this->ok(Request::METHOD_GET, self::ANCHOR, [], $editor);
            self::assertTrue($article['published']);
            self::assertSame(['en' => 'Site launch', 'fr' => 'Lancement du site'], $article['translations']['title'] ?? null);
        }
    }

    /**
     * Non traduit, un article se lit en anglais ; un identifiant se lit en majuscules aussi.
     */
    public function testGetArticleNotTranslatedFallsBackToEnglish(): void
    {
        $article = $this->ok(Request::METHOD_GET, self::ARTICLES . '/' . strtoupper(NewsTestDataSeeder::ADMIN_ARTICLE_ID), ['headers' => ['Accept-Language' => 'fr']]);

        self::assertSame(['Summer sale', NewsTestDataSeeder::ADMIN_ARTICLE_ID], [$article['title'], $article['id']]);
    }

    public function testGetArticleFailures(): void
    {
        $this->fails(Request::METHOD_GET, self::ARTICLES . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, ['headers' => ['Accept-Language' => 'fr']], message: 'Article introuvable.');
        $this->fails(Request::METHOD_GET, self::ARTICLES . '/invalid-uuid', Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::ANCHOR, Response::HTTP_UNAUTHORIZED, ['auth_bearer' => $this->getToken('user_member', time() - 60)]);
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

    public static function provideAcceptedArticles(): Generator
    {
        $content = ['en' => 'Everything must go.'];

        yield 'Shortest texts' => [['title' => ['en' => 'Ab', 'fr' => 'Cd'], 'content' => ['en' => 'ab', 'fr' => 'cd']], 'ab'];
        // Deux octets par caractère : les bornes comptent des caractères.
        yield 'Longest texts' => [['title' => ['en' => str_repeat('é', 100), 'fr' => str_repeat('é', 100)], 'content' => ['en' => str_repeat('é', 5000), 'fr' => str_repeat('é', 5000)]], str_repeat('e', 100)];
        yield 'Slug cut at its longest' => [['title' => ['en' => str_repeat('ß', 100)], 'content' => $content], str_repeat('s', 128)];
        yield 'Another alphabet' => [['title' => ['en' => '日本語'], 'content' => $content], 'ri-ben-yu'];
        yield 'Markup, lines and emoji' => [['title' => ['en' => 'A <b>big</b> sale 👋'], 'content' => ['en' => "<script>x</script>\r\n\tTab 👋"]], 'a-b-big-b-sale'];
        // Seule la traduction anglaise rend un titre unique.
        yield 'English title used in French elsewhere' => [['title' => ['en' => 'Lancement du site'], 'content' => $content], 'lancement-du-site'];
    }

    /**
     * @param array<string, array<string, string>> $payload
     */
    #[DataProvider('provideAcceptedArticles')]
    public function testPostArticleKeepsTheTextsAsWritten(array $payload, string $slug): void
    {
        $article = $this->ok(Request::METHOD_POST, self::ARTICLES, ['json' => $payload], 'user_moder', Response::HTTP_CREATED);

        self::assertSame($slug, $article['slug']);
        self::assertSame($payload, $article['translations']);
        self::assertSame($payload, $this->ok(Request::METHOD_GET, self::ARTICLES . '/' . $article['id'], [], 'user_moder')['translations']);
    }

    /**
     * Les espaces autour d'un texte sont retirés, et ne comptent pas dans sa longueur.
     */
    public function testTheSpacesAroundTheTextsOfAnArticleAreRemoved(): void
    {
        $title = ['en' => str_repeat('b', 100), 'fr' => str_repeat('é', 100)];
        $content = ['en' => str_repeat('é', 5000), 'fr' => 'Oui'];
        $spaced = static fn (array $texts): array => array_map(static fn (string $text): string => ' ' . $text . "\n", $texts);

        $article = $this->ok(Request::METHOD_POST, self::ARTICLES, ['json' => ['title' => $spaced($title), 'content' => $spaced($content)]], 'user_moder', Response::HTTP_CREATED);
        self::assertSame(['title' => $title, 'content' => $content], $article['translations']);

        $title['en'] = str_repeat('c', 100);
        $article = $this->patch(self::ARTICLES . '/' . $article['id'], ['title' => $spaced($title), 'content' => $spaced($content)], 'user_moder');
        self::assertSame(['title' => $title, 'content' => $content], $article['translations']);
    }

    /**
     * L'auteur, le slug et la publication ne se demandent pas.
     */
    public function testPostArticleIgnoresWhatItsWriterMayNotChoose(): void
    {
        $article = $this->ok(Request::METHOD_POST, self::ARTICLES, ['json' => [
            'title' => ['en' => 'Spring sale'],
            'content' => ['en' => 'Everything must go.'],
            'published' => true,
            'slug' => 'mine',
            'nbComment' => 50,
            'member' => ['userAccountId' => $this->userIdOf('user_member')],
        ]], 'user_admin', Response::HTTP_CREATED);

        self::assertSame([false, 'spring-sale', 0], [$article['published'], $article['slug'], $article['nbComment']]);
        self::assertSame($this->userIdOf('user_admin'), $article['member']['userAccountId'] ?? null);
        self::assertArrayNotHasKey('imageUrl', $article);
    }

    public static function providePostArticleFailures(): Generator
    {
        $valid = ['title' => ['en' => 'Spring sale'], 'content' => ['en' => 'Everything must go.']];
        $tooShort = 'This value is too short. It should have 2 characters or more.';

        yield 'Anonymous' => [null, $valid, Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => ['user_member', $valid, Response::HTTP_FORBIDDEN, null];
        yield 'Content too short' => ['user_moder', ['content' => ['en' => 'A']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: ' . $tooShort];
        yield 'Content too long' => ['user_moder', ['content' => ['en' => str_repeat('a', 5001)]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: This value is too long. It should have 5000 characters or less.'];
        yield 'Title is a number' => ['user_moder', ['title' => ['en' => 12]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value should be of type string.'];
        yield 'Content is a number' => ['user_moder', ['content' => ['en' => 12]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: This value should be of type string.'];
        yield 'English missing' => ['user_moder', ['title' => ['fr' => 'Soldes']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This field is missing.'];
        yield 'Unknown language' => ['user_moder', ['title' => ['en' => 'Spring sale', 'de' => 'Frühling']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[de]: This field was not expected.'];
        yield 'Title too long' => ['user_moder', ['title' => ['en' => str_repeat('é', 101)]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value is too long. It should have 100 characters or less.'];
        yield 'French too short, twice' => ['user_moder', ['title' => ['en' => 'Good', 'fr' => 'x'], 'content' => ['en' => 'Good', 'fr' => 'x']], Response::HTTP_UNPROCESSABLE_ENTITY, "title[fr]: {$tooShort}\ncontent[fr]: {$tooShort}"];
        yield 'French empty' => ['user_moder', ['title' => ['en' => 'Good', 'fr' => null]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'title[fr]: This value should not be blank.'];
        yield 'Only spaces' => ['user_moder', ['title' => ['en' => '   ']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, "title[en]: This value should not be blank.\ntitle[en]: {$tooShort}"];
        yield 'Too short without its spaces' => ['user_moder', ['content' => ['en' => ' A ']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: ' . $tooShort];
        yield 'Nothing' => ['user_moder', [], Response::HTTP_UNPROCESSABLE_ENTITY, "title: This value should not be blank.\ncontent: This value should not be blank."];
        yield 'Title in one language only' => ['user_moder', ['title' => 'Spring sale'] + $valid, Response::HTTP_BAD_REQUEST, null];
        yield 'Title is null' => ['user_moder', ['title' => null] + $valid, Response::HTTP_BAD_REQUEST, null];
        yield 'Control character' => ['user_moder', ['title' => ['en' => "Spring\0sale"]] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'A text cannot contain control characters.'];
        yield 'Title without letter nor digit' => ['user_moder', ['title' => ['en' => '!!!']] + $valid, Response::HTTP_UNPROCESSABLE_ENTITY, 'The title or name must contain at least one letter or digit.'];
        yield 'Title already used' => ['user_moder', ['title' => ['en' => 'Summer sale']] + $valid, Response::HTTP_CONFLICT, 'An article already has this title.'];
        yield 'Title already used, written otherwise' => ['user_moder', ['title' => ['en' => 'SUMMER  sale!']] + $valid, Response::HTTP_CONFLICT, 'An article already has this title.'];
        yield 'Title of a pending article' => ['user_moder_1', ['title' => ['en' => 'Winter sale']] + $valid, Response::HTTP_CONFLICT, 'An article already has this title.'];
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

    /**
     * Une langue absente du champ envoyé est effacée ; un champ absent, ou `null`, ne change pas.
     */
    public function testPatchArticleReplacesAWholeTranslatedField(): void
    {
        $article = $this->patch(self::ANCHOR, ['title' => ['en' => 'Site Launch!'], 'content' => null], 'user_moder');

        self::assertSame(['en' => 'Site Launch!'], $article['translations']['title'] ?? null);
        self::assertSame(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'], $article['translations']['content'] ?? null);
        self::assertSame(['site-launch', true], [$article['slug'], $article['published']]);
        self::assertGreaterThan($article['createdAt'], $article['updatedAt']);
    }

    /**
     * Même `published` à `null`, qu'un modérateur a donc le droit d'envoyer.
     */
    public function testPatchArticleWithNothingToChangeLeavesItAsItWas(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ANCHOR, [], 'user_moder');

        self::assertSame($before, $this->patch(self::ANCHOR, ['title' => null, 'content' => null, 'published' => null], 'user_moder'));
        self::assertSame($before, $this->patch(self::ANCHOR, ['title' => ['fr' => 'Lancement du site', 'en' => 'Site launch']], 'user_moder'));
    }

    /**
     * Retiré, l'article disparaît pour les autres avec ses commentaires, qu'il retrouve republié.
     */
    public function testPatchArticleUnpublishesItWithItsComments(): void
    {
        $comments = self::COMMENTS . '?article=' . NewsTestDataSeeder::ANCHOR_ID;

        self::assertFalse($this->patch(self::ANCHOR, ['published' => false], 'user_admin')['published']);
        $this->fails(Request::METHOD_GET, self::ANCHOR, Response::HTTP_NOT_FOUND, [], 'user_member');
        $this->fails(Request::METHOD_GET, $comments, Response::HTTP_NOT_FOUND, [], 'user_member');
        self::assertSame(['Summer sale'], array_column($this->ok(Request::METHOD_GET, self::ARTICLES), 'title'));

        self::assertTrue($this->patch(self::ANCHOR, ['published' => true], 'user_admin')['published']);
        self::assertCount(2, $this->ok(Request::METHOD_GET, $comments));
    }

    public function testPatchArticleWithoutAuthorIsLeftToTheAdministrator(): void
    {
        $orphan = self::ARTICLES . '/' . NewsTestDataSeeder::ORPHAN_ID;

        self::assertSame('Fixed.', $this->patch($orphan, ['content' => ['en' => 'Fixed.']], 'user_admin')['content']);
        $this->fails(Request::METHOD_PATCH, $orphan, Response::HTTP_FORBIDDEN, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['content' => ['en' => 'Taken.']]], 'user_moder');
    }

    public static function providePatchArticleFailures(): Generator
    {
        yield 'Its author publishing' => [self::ANCHOR, ['published' => false], 'user_moder', Response::HTTP_FORBIDDEN, 'Only the administrator can publish or unpublish an article.'];
        yield 'Another moderator' => [self::ANCHOR, ['content' => ['en' => 'Hijacked.']], 'user_moder_1', Response::HTTP_FORBIDDEN, 'Only the administrator or the moderator who wrote this article can change it.'];
        yield 'Member' => [self::ANCHOR, ['content' => ['en' => 'Hijacked.']], 'user_member', Response::HTTP_FORBIDDEN, null];
        yield 'Title of another article' => [self::ANCHOR, ['title' => ['en' => 'Summer sale']], 'user_admin', Response::HTTP_CONFLICT, 'An article already has this title.'];
        yield 'Title too short' => [self::ANCHOR, ['title' => ['en' => 'A']], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value is too short. It should have 2 characters or more.'];
        yield 'Title too short without its spaces' => [self::ANCHOR, ['title' => ['en' => ' A ']], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value is too short. It should have 2 characters or more.'];
        yield 'Title is a number' => [self::ANCHOR, ['title' => ['en' => 12]], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This value should be of type string.'];
        yield 'Content is a number' => [self::ANCHOR, ['content' => ['en' => 12]], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'content[en]: This value should be of type string.'];
        yield 'Its author publishing what is already published' => [self::ANCHOR, ['published' => true], 'user_moder', Response::HTTP_FORBIDDEN, 'Only the administrator can publish or unpublish an article.'];
        yield 'No language' => [self::ANCHOR, ['title' => []], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This field is missing.'];
        yield 'French alone' => [self::ANCHOR, ['title' => ['fr' => 'Titre']], 'user_admin', Response::HTTP_UNPROCESSABLE_ENTITY, 'title[en]: This field is missing.'];
        yield 'Publication is a text' => [self::ANCHOR, ['published' => 'false'], 'user_admin', Response::HTTP_BAD_REQUEST, null];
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

    /**
     * Tout ou rien : la correction qui accompagne une publication refusée n'est pas gardée.
     */
    public function testPatchArticleRefusedChangesNothing(): void
    {
        $headers = ['headers' => ['Content-Type' => self::MERGE_PATCH, 'Accept-Language' => 'fr']];

        $this->fails(Request::METHOD_PATCH, self::PENDING, Response::HTTP_FORBIDDEN, $headers + ['json' => ['content' => ['en' => 'Changed.'], 'published' => true]], 'user_moder', "Seul l'administrateur peut publier ou dépublier un article.");
        $this->fails(Request::METHOD_PATCH, self::PENDING, Response::HTTP_CONFLICT, $headers + ['json' => ['content' => ['en' => 'Changed.'], 'published' => true]], 'user_admin');

        $article = $this->ok(Request::METHOD_GET, self::PENDING, [], 'user_moder');
        self::assertSame(['Content of Winter sale', false], [$article['content'], $article['published']]);
    }

    public function testDeleteArticleByTheAdministratorEvenWithoutAuthor(): void
    {
        $orphan = self::ARTICLES . '/' . NewsTestDataSeeder::ORPHAN_ID;

        $this->fails(Request::METHOD_DELETE, $orphan, Response::HTTP_FORBIDDEN, [], 'user_moder');
        $this->ok(Request::METHOD_DELETE, $orphan, [], 'user_admin', Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_DELETE, $orphan, Response::HTTP_NOT_FOUND, [], 'user_admin', 'Article not found.');
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::ARTICLES, [], 'user_admin'));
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

    public static function provideImageFailures(): Generator
    {
        $png = base64_decode(self::PNG, true);

        yield 'Anonymous' => [null, $png, Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => ['user_member', $png, Response::HTTP_FORBIDDEN, null];
        yield 'Unknown article' => ['user_moder', $png, Response::HTTP_NOT_FOUND, 'Article introuvable.', self::ARTICLES . '/' . self::UNKNOWN_ID];
        yield 'Not an image' => ['user_moder', 'not an image', Response::HTTP_UNPROCESSABLE_ENTITY, 'Veuillez envoyer une image valide (PNG ou JPEG) : « text/plain » reçu.'];
        yield 'A GIF' => ['user_moder', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF!\xF9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;", Response::HTTP_UNPROCESSABLE_ENTITY, 'Veuillez envoyer une image valide (PNG ou JPEG) : « image/gif » reçu.'];
        yield 'Too wide' => ['user_moder', self::pngOf(1281, 960), Response::HTTP_UNPROCESSABLE_ENTITY, "L'image doit mesurer au plus 1280x960 pixels."];
        yield 'Too high' => ['user_moder', self::pngOf(1280, 961), Response::HTTP_UNPROCESSABLE_ENTITY, "L'image doit mesurer au plus 1280x960 pixels."];
        yield 'Too heavy' => ['user_moder', $png . str_repeat('x', 2 * 1024 * 1024), Response::HTTP_UNPROCESSABLE_ENTITY, "L'image doit peser au plus 2097152 octets."];
        yield 'Empty' => ['user_moder', '', Response::HTTP_UNPROCESSABLE_ENTITY, 'Veuillez envoyer une image.'];
    }

    /**
     * Un dépôt refusé ne laisse rien, et l'article garde son image.
     */
    #[DataProvider('provideImageFailures')]
    public function testPostImageFailures(?string $username, string $contents, int $code, ?string $message, string $article = self::ANCHOR): void
    {
        $upload = $this->imageUpload($contents);
        $upload['headers'] = ['Content-Type' => 'multipart/form-data', 'Accept-Language' => 'fr'];

        $this->fails(Request::METHOD_POST, $article . '/image', $code, $upload, $username, $message);

        self::assertSame([], InMemoryArticleImageStorage::stored());
        self::assertSame('/uploads/images/community/news/' . NewsTestDataSeeder::ANCHOR_IMAGE, $this->ok(Request::METHOD_GET, self::ANCHOR)['imageUrl']);
    }

    public function testPostImageWithoutFileIsRefused(): void
    {
        $this->fails(Request::METHOD_POST, self::ANCHOR . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, ['headers' => ['Content-Type' => 'multipart/form-data']], 'user_moder', 'imageFile: Please upload an image.');
    }

    public function testPostImageAtItsLargest(): void
    {
        $article = $this->ok(Request::METHOD_POST, self::ANCHOR . '/image', $this->imageUpload(self::pngOf(1280, 960)), 'user_moder');

        self::assertTrue(InMemoryArticleImageStorage::has(basename((string) $article['imageUrl'])));
        self::assertTrue($article['published']);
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

    public static function provideCommentPages(): Generator
    {
        yield 'First page' => [['itemsPerPage' => '1'], ['Great article!']];
        yield 'Second page' => [['itemsPerPage' => '1', 'page' => '2'], ['Nice reading.']];
        yield 'After the last page' => [['page' => '5'], []];
        yield 'Unreadable page' => [['page' => 'abc'], ['Great article!', 'Nice reading.']];
        yield 'The order cannot be changed' => [['order' => ['createdAt' => 'desc']], ['Great article!', 'Nice reading.']];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expected
     */
    #[DataProvider('provideCommentPages')]
    public function testColCommentIsPaginated(array $query, array $expected): void
    {
        $response = $this->request(Request::METHOD_GET, self::COMMENTS, ['query' => ['article' => strtoupper(NewsTestDataSeeder::ANCHOR_ID)] + $query]);

        self::assertNotNull($response);
        self::assertSame($expected, array_column($response->toArray(), 'content'));
        self::assertSame('2', $response->getHeaders()['x-total-count'][0]);
        self::assertSame(isset($query['itemsPerPage']) ? '2' : '1', $response->getHeaders()['x-total-pages'][0]);
    }

    public static function provideColCommentFailures(): Generator
    {
        yield 'Without article' => [[], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value should not be blank.'];
        yield 'Empty article' => [['article' => ''], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value should not be blank.'];
        yield 'Invalid article' => [['article' => 'invalid-uuid'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value is not a valid UUID.'];
        yield 'Several articles' => [['article' => [NewsTestDataSeeder::ANCHOR_ID]], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value should be of type string.'];
        yield 'Unreadable article' => [['article' => "\xFF"], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'article: This value is not a valid UUID.'];
        yield 'Unknown article' => [['article' => self::UNKNOWN_ID], null, Response::HTTP_NOT_FOUND, 'Article not found.'];
        yield 'Pending article, as a visitor' => [['article' => NewsTestDataSeeder::PENDING_ID], null, Response::HTTP_NOT_FOUND];
        yield 'Pending article, as another moderator' => [['article' => NewsTestDataSeeder::PENDING_ID], 'user_moder_1', Response::HTTP_NOT_FOUND];
    }

    /**
     * @param array<string, mixed> $query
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

    public static function provideAcceptedComments(): Generator
    {
        yield 'Shortest' => ['abcde'];
        yield 'Longest, with accents' => [str_repeat('é', 1000)];
        yield 'Several lines, markup and emoji' => ["One\r\n\t<b>two</b> 👋"];
    }

    /**
     * L'auteur est celui qui écrit, quoi que dise le corps.
     */
    #[DataProvider('provideAcceptedComments')]
    public function testPostCommentKeepsTheTextAsWritten(string $content): void
    {
        $comment = $this->ok(Request::METHOD_POST, self::COMMENTS, ['json' => [
            'articleId' => NewsTestDataSeeder::ANCHOR_ID,
            'content' => $content,
            'authorId' => $this->userIdOf('user_admin'),
            'member' => ['userAccountId' => $this->userIdOf('user_admin')],
        ]], 'user_member', Response::HTTP_CREATED);

        self::assertSame($content, $comment['content']);
        self::assertSame($this->userIdOf('user_member'), $comment['member']['userAccountId'] ?? null);
        self::assertSame($comment['createdAt'], $comment['updatedAt']);
        self::assertSame($content, $this->ok(Request::METHOD_GET, self::COMMENTS . '/' . $comment['id'], [], 'user_member')['content']);
    }

    public static function providePostCommentFailures(): Generator
    {
        $anchor = ['articleId' => NewsTestDataSeeder::ANCHOR_ID];
        $comment = ['content' => 'Great article!'];

        yield 'Anonymous' => [null, $anchor + $comment, Response::HTTP_UNAUTHORIZED, null];
        yield 'Pending article, even by its author' => ['user_moder', ['articleId' => NewsTestDataSeeder::PENDING_ID] + $comment, Response::HTTP_NOT_FOUND, 'Article introuvable.'];
        yield 'Unknown article' => ['user_member', ['articleId' => self::UNKNOWN_ID] + $comment, Response::HTTP_NOT_FOUND, 'Article introuvable.'];
        yield 'Invalid article' => ['user_member', ['articleId' => 'invalid-uuid'] + $comment, Response::HTTP_UNPROCESSABLE_ENTITY, "articleId: Cette valeur n'est pas un UUID valide."];
        yield 'Too short' => ['user_member', $anchor + ['content' => 'Oups'], Response::HTTP_UNPROCESSABLE_ENTITY, 'content: Le commentaire doit contenir au moins 5 caractères.'];
        yield 'Too short without its spaces' => ['user_member', $anchor + ['content' => ' Oups '], Response::HTTP_UNPROCESSABLE_ENTITY, 'content: Le commentaire doit contenir au moins 5 caractères.'];
        yield 'Only spaces' => ['user_member', $anchor + ['content' => '       '], Response::HTTP_UNPROCESSABLE_ENTITY, "content: Cette valeur ne doit pas être vide.\ncontent: Le commentaire doit contenir au moins 5 caractères."];
        yield 'Too long' => ['user_member', $anchor + ['content' => str_repeat('é', 1001)], Response::HTTP_UNPROCESSABLE_ENTITY, 'content: Le commentaire doit contenir au plus 1000 caractères.'];
        yield 'Nothing' => ['user_member', [], Response::HTTP_UNPROCESSABLE_ENTITY, "articleId: Cette valeur ne doit pas être vide.\ncontent: Cette valeur ne doit pas être vide."];
        yield 'Content is null' => ['user_member', $anchor + ['content' => null], Response::HTTP_BAD_REQUEST, null];
        yield 'Content is a number' => ['user_member', $anchor + ['content' => 12345], Response::HTTP_BAD_REQUEST, null];
        yield 'Control character' => ['user_member', $anchor + ['content' => "Great\x01 article"], Response::HTTP_UNPROCESSABLE_ENTITY, null];
    }

    /**
     * Un refus n'est pas compté.
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('providePostCommentFailures')]
    public function testPostCommentFailures(?string $username, array $payload, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_POST, self::COMMENTS, $code, ['headers' => ['Accept-Language' => 'fr'], 'json' => $payload], $username, $message);

        self::assertSame(2, $this->ok(Request::METHOD_GET, self::ANCHOR)['nbComment']);
    }

    /**
     * Le commentaire ne change ni d'article, ni d'auteur, ni de date de création, même corrigé par un modérateur.
     */
    public function testPatchCommentChangesItsContentOnly(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::MEMBER_COMMENT, [], 'user_member');
        $after = $this->patch(self::MEMBER_COMMENT, ['content' => '  Moderated.  ', 'articleId' => NewsTestDataSeeder::ADMIN_ARTICLE_ID], 'user_moder');

        self::assertGreaterThan($before['updatedAt'], $after['updatedAt']);
        self::assertSame(['content' => 'Moderated.', 'updatedAt' => $after['updatedAt']] + $before, ['content' => $after['content'], 'updatedAt' => $after['updatedAt']] + $after);
    }

    public function testTheSpacesAroundACommentAreRemoved(): void
    {
        $content = str_repeat('é', 1000);

        $comment = $this->ok(Request::METHOD_POST, self::COMMENTS, ['json' => ['articleId' => NewsTestDataSeeder::ANCHOR_ID, 'content' => " {$content}\n"]], 'user_member', Response::HTTP_CREATED);
        self::assertSame($content, $comment['content']);
        self::assertSame($content, $this->patch(self::MEMBER_COMMENT, ['content' => " {$content}\n"], 'user_member')['content']);
    }

    public function testPatchCommentWithTheSameContentLeavesItAsItWas(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::MEMBER_COMMENT, [], 'user_member');

        self::assertSame($before, $this->patch(self::MEMBER_COMMENT, ['content' => 'Great article!'], 'user_member'));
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
        yield 'Patch, too short' => [Request::METHOD_PATCH, self::MEMBER_COMMENT, ['json' => ['content' => 'Ok']] + $patch, 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY, 'content: The comment must be at least 5 characters long.'];
        yield 'Patch, nothing' => [Request::METHOD_PATCH, self::MEMBER_COMMENT, ['json' => []] + $patch, 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY, 'content: This value should not be blank.'];
        yield 'Patch, unknown' => [Request::METHOD_PATCH, self::COMMENTS . '/' . self::UNKNOWN_ID, $patch, 'user_admin', Response::HTTP_NOT_FOUND, 'Comment not found.'];
        yield 'Patch, anonymous' => [Request::METHOD_PATCH, self::MEMBER_COMMENT, $patch, null, Response::HTTP_UNAUTHORIZED, null];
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

    /**
     * Son jeton survit quelques minutes à son compte. Un membre pas encore connu ici, lui, écrit.
     */
    public function testADeletedAccountMayNotWriteAnyMore(): void
    {
        $this->getManager()->getConnection()->executeStatement(
            "UPDATE member SET status = 'deleted' WHERE user_account_id IN (?, ?)",
            [$this->userIdOf('user_moder'), $this->userIdOf('user_member')],
        );
        $french = ['headers' => ['Accept-Language' => 'fr']];
        $comment = ['json' => ['articleId' => NewsTestDataSeeder::ANCHOR_ID, 'content' => 'Great article!']];
        $article = ['json' => ['title' => ['en' => 'Spring sale'], 'content' => ['en' => 'Everything must go.']]];

        $this->fails(Request::METHOD_POST, self::COMMENTS, Response::HTTP_FORBIDDEN, $comment + $french, 'user_member', 'Ce compte a été supprimé.');
        $this->fails(Request::METHOD_POST, self::ARTICLES, Response::HTTP_FORBIDDEN, $article + $french, 'user_moder', 'Ce compte a été supprimé.');
        self::assertSame(2, $this->ok(Request::METHOD_GET, self::ANCHOR)['nbComment']);

        $this->ok(Request::METHOD_POST, self::COMMENTS, $comment, 'user_member_1', Response::HTTP_CREATED);
        $this->ok(Request::METHOD_POST, self::ARTICLES, $article, 'user_moder_1', Response::HTTP_CREATED);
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

    /**
     * L'en-tête d'un PNG de cette taille : `getimagesize()` n'en lit pas plus.
     */
    private static function pngOf(int $width, int $height): string
    {
        $header = 'IHDR' . pack('NNC5', $width, $height, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1A\n" . pack('N', 13) . $header . pack('N', crc32($header));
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
