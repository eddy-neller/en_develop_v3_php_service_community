<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Jukebox;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemorySongAudioStorage;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrat de `/api/jukebox` de l'API en_develop_v2, aux écarts près que décrivent
 * `JukeboxCategoryResource` et `JukeboxSongResource`.
 *
 * Lire est public ; toute écriture est réservée à l'administrateur (`user_admin`). Le stockage est
 * en mémoire, mais le MP3 est lu par le vrai getID3 : les fichiers envoyés sont de vrais MP3,
 * fabriqués par `mp3()`.
 */
final class JukeboxTest extends BaseTest
{
    private const string CATEGORIES = self::URL_API . 'community/jukebox/categories';

    private const string SONGS = self::URL_API . 'community/jukebox/songs';

    private const string UNKNOWN = '1a2b3c4d-0099-4a00-8000-000000000099';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemorySongAudioStorage::reset();

        parent::setUp();
    }

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $categories = $container->get(CategoryRepositoryInterface::class);
        $songs = $container->get(SongRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$categories instanceof CategoryRepositoryInterface || !$songs instanceof SongRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Jukebox test data services not found.');
        }

        new JukeboxTestDataSeeder($categories, $songs, $transactional)->seed();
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

    // ---- Catégories : lecture ----

    public function testACategoryDescribesItsPlaceInTheTree(): void
    {
        $rock = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::ROCK));
        $heavy = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY));

        self::assertSame([0, 1, 3], [$rock['level'], $rock['nbSong'], $rock['nbSongTotal']]);
        self::assertSame(['Metal'], array_column($rock['children'], 'title'));
        self::assertTrue($rock['hasChildren']);
        self::assertSame(1, $rock['nbChildren']);
        self::assertSame([2, 2, 2], [$heavy['level'], $heavy['nbSong'], $heavy['nbSongTotal']]);
        self::assertFalse($heavy['hasChildren']);
        self::assertSame(0, $heavy['nbChildren']);
        self::assertSame(['Rock', 'Metal'], array_column($heavy['ancestors'], 'title'));
        self::assertSame(JukeboxTestDataSeeder::METAL, $heavy['parentId']);
        self::assertArrayHasKey('updatedAt', $heavy);
    }

    public static function provideCategoryLists(): Generator
    {
        $all = ['Heavy', 'Jazz', 'Metal', 'Rock'];

        yield 'Every category, by title' => [[], $all];
        yield 'Roots' => [['level' => 0], ['Jazz', 'Rock']];
        yield 'Second level' => [['level' => '1'], ['Metal']];
        yield 'Deeper than the tree' => [['level' => 9], []];
        yield 'Children of Rock' => [['parent' => JukeboxTestDataSeeder::ROCK], ['Metal']];
        yield 'Children of Rock, in upper case' => [['parent' => strtoupper(JukeboxTestDataSeeder::ROCK)], ['Metal']];
        yield 'Children of a leaf' => [['parent' => JukeboxTestDataSeeder::HEAVY], []];
        yield 'Children of an unknown category' => [['parent' => self::UNKNOWN], []];
        yield 'Level and parent' => [['level' => 1, 'parent' => JukeboxTestDataSeeder::ROCK], ['Metal']];
        yield 'Level and parent that exclude each other' => [['level' => 0, 'parent' => JukeboxTestDataSeeder::ROCK], []];

        // Un niveau illisible ne filtre pas.
        foreach (['-1', '', 'abc', '1.0', ['1']] as $unreadable) {
            yield sprintf('Unreadable level %s', json_encode($unreadable)) => [['level' => $unreadable], $all];
        }

        // Ex aequo (Metal et Heavy, deux morceaux chacune) : l'identifiant départage.
        yield 'By branch total' => [['order' => ['nbSongTotal' => 'desc']], ['Rock', 'Metal', 'Heavy', 'Jazz']];
        yield 'By branch total, then by title' => [['order' => ['nbSongTotal' => 'asc', 'title' => 'asc']], ['Jazz', 'Heavy', 'Metal', 'Rock']];
        yield 'By own songs' => [['order' => ['nbSong' => 'desc']], ['Heavy', 'Rock', 'Metal', 'Jazz']];
        yield 'Deepest first' => [['order' => ['level' => 'desc']], ['Heavy', 'Metal', 'Rock', 'Jazz']];
        yield 'By level, then by title backwards' => [['order' => ['level' => 'asc', 'title' => 'desc']], ['Rock', 'Jazz', 'Metal', 'Heavy']];
        yield 'From the last title' => [['order' => ['title' => 'desc']], ['Rock', 'Metal', 'Jazz', 'Heavy']];
        yield 'Unknown field' => [['order' => ['slug' => 'desc']], $all];
        yield 'Unknown direction' => [['order' => ['title' => 'sideways']], $all];
        yield 'Order without a field' => [['order' => 'title'], $all];

        yield 'By title' => [['q' => 'HEA'], ['Heavy']];
        yield 'Search with spaces around and accents' => [['q' => ' MÉT '], ['Metal']];
        yield 'Search and level' => [['q' => 'k', 'level' => 0], ['Rock']];
        yield 'Search without any result' => [['q' => 'absent'], []];
        yield 'Search for a percent sign' => [['q' => '%'], []];
        yield 'Empty search' => [['q' => ''], $all];
        yield 'Search given as a list' => [['q' => ['rock']], $all];

        yield 'Paginated' => [['itemsPerPage' => 3, 'page' => 2], ['Rock'], 4, 2];
        yield 'Beyond the last page' => [['page' => 99], [], 4, 1];
        yield 'More than the maximum per page' => [['itemsPerPage' => 1000], $all];
        yield 'Unreadable page and size' => [['page' => 'abc', 'itemsPerPage' => '0'], $all];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $titles
     */
    #[DataProvider('provideCategoryLists')]
    public function testTheCategoryListFiltersAndSorts(array $query, array $titles, ?int $total = null, ?int $pages = null): void
    {
        self::assertSame($titles, array_column($this->page(self::CATEGORIES, $query, $total ?? count($titles), $pages), 'title'));
    }

    /**
     * Le menu lit la liste : elle dit s'il faut déplier une catégorie, sans rien lui apprendre de plus.
     */
    public function testTheCategoryListShowsWhatAMenuNeeds(): void
    {
        $rock = $this->ok(Request::METHOD_GET, self::CATEGORIES)[3];

        self::assertSame(
            ['id', 'title', 'slug', 'level', 'nbSong', 'nbSongTotal', 'hasChildren', 'nbChildren', 'createdAt'],
            array_keys($rock),
        );
        self::assertSame([JukeboxTestDataSeeder::ROCK, 'rock', 0, 1, 3, true, 1], [$rock['id'], $rock['slug'], $rock['level'], $rock['nbSong'], $rock['nbSongTotal'], $rock['hasChildren'], $rock['nbChildren']]);
    }

    public function testTheCategoryListSortsByCreationDate(): void
    {
        $this->createCategory(['title' => 'Music']);

        self::assertSame('Music', $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['order' => ['createdAt' => 'desc']]])[0]['title']);
        self::assertSame('Rock', $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['order' => ['createdAt' => 'asc']]])[0]['title']);
    }

    public function testTheSearchReadsTheDescription(): void
    {
        $this->patchCategory(JukeboxTestDataSeeder::JAZZ, ['description' => 'Né à la Nouvelle-Orléans']);

        self::assertSame(['Jazz'], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['q' => 'orleans']]), 'title'));
    }

    /**
     * Ni la casse ni les accents ne changent la place d'un titre, dans la liste, sous sa catégorie
     * parente et dans le tri des morceaux.
     */
    public function testATitleIsSortedWithoutItsCaseNorItsAccents(): void
    {
        $created = [];
        foreach (['Zoo' => JukeboxTestDataSeeder::HEAVY_SONG, 'zebra' => JukeboxTestDataSeeder::HEAVY_LAST_SONG, 'Éclair' => JukeboxTestDataSeeder::ROCK_SONG] as $title => $item) {
            $created[$title] = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => ['title' => $title, 'parentId' => JukeboxTestDataSeeder::JAZZ]], 'user_admin', Response::HTTP_CREATED)['id'];
            $this->ok(Request::METHOD_PATCH, self::SONGS . '/' . $item, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['categoryId' => $created[$title]]], 'user_admin');
        }
        $sorted = ['Éclair', 'zebra', 'Zoo'];
        $query = ['parent' => JukeboxTestDataSeeder::JAZZ];

        self::assertSame($sorted, array_column($this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query]), 'title'));
        self::assertSame(array_reverse($sorted), array_column($this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query + ['order' => ['title' => 'desc']]]), 'title'));
        self::assertSame($sorted, array_column($this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ))['children'], 'title'));
        self::assertSame(
            [JukeboxTestDataSeeder::ROCK_SONG, JukeboxTestDataSeeder::HEAVY_LAST_SONG, JukeboxTestDataSeeder::HEAVY_SONG],
            array_column($this->ok(Request::METHOD_GET, self::SONGS, ['query' => ['order' => ['category.title' => 'asc']]]), 'id'),
        );
    }

    public function testAnUnknownCategoryIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->category(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/not-a-uuid', Response::HTTP_NOT_FOUND);
    }

    public function testAnIdentifierIsReadWhateverItsCase(): void
    {
        self::assertSame('Heavy', $this->ok(Request::METHOD_GET, $this->category(strtoupper(JukeboxTestDataSeeder::HEAVY)))['title']);
        self::assertSame(JukeboxTestDataSeeder::HEAVY_SONG, $this->ok(Request::METHOD_GET, $this->song(strtoupper(JukeboxTestDataSeeder::HEAVY_SONG)))['id']);
    }

    // ---- Catégories : écriture ----

    public function testAnAdministratorCreatesASubcategory(): void
    {
        $created = $this->ok(Request::METHOD_POST, self::CATEGORIES, [
            'json' => ['title' => 'Thrash', 'description' => 'Faster than heavy.', 'parentId' => JukeboxTestDataSeeder::METAL],
        ], 'user_admin', Response::HTTP_CREATED);

        self::assertSame('thrash', $created['slug']);
        self::assertSame(2, $created['level']);
        self::assertSame(['Rock', 'Metal'], array_column($created['ancestors'], 'title'));

        $metal = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::METAL));
        self::assertSame(['Heavy', 'Thrash'], array_column($metal['children'], 'title'));
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $expected
     */
    #[DataProvider('provideCreations')]
    public function testACreatedCategoryIsReadAsItWasWritten(array $payload, array $expected): void
    {
        $created = $this->createCategory($payload);

        self::assertSame($expected, array_intersect_key($created, $expected));
        self::assertSame([0, 0, false, 0, []], [$created['nbSong'], $created['nbSongTotal'], $created['hasChildren'], $created['nbChildren'], $created['children']]);
        self::assertSame($created['createdAt'], $created['updatedAt']);
        self::assertSame($created, $this->ok(Request::METHOD_GET, $this->category($created['id'])));
    }

    public static function provideCreations(): Generator
    {
        $longest = str_repeat('é', 100);

        yield 'Shortest title' => [['title' => 'Ab'], ['title' => 'Ab', 'slug' => 'ab', 'level' => 0]];
        yield 'Longest title' => [['title' => $longest], ['title' => $longest]];
        yield 'Longest description' => [['title' => 'Music', 'description' => str_repeat('é', 1000)], ['description' => str_repeat('é', 1000)]];
        // Les espaces autour sont retirés : ils ne comptent pas dans la longueur.
        yield 'Longest texts, with spaces around' => [
            ['title' => " {$longest} ", 'description' => ' ' . str_repeat('é', 1000) . "\n"],
            ['title' => $longest, 'description' => str_repeat('é', 1000)],
        ];
        yield 'Spaces around' => [['title' => '  Music ', 'description' => " About it\n"], ['title' => 'Music', 'slug' => 'music', 'description' => 'About it']];
        yield 'Another alphabet' => [['title' => '東京'], ['title' => '東京', 'slug' => 'dong-jing']];
        yield 'Description on several lines' => [['title' => 'Music', 'description' => "One\nTwo"], ['description' => "One\nTwo"]];
        yield 'Null means a root' => [['title' => 'Music', 'description' => null, 'parentId' => null], ['level' => 0, 'ancestors' => []]];
        yield 'Parent in upper case' => [['title' => 'Music', 'parentId' => strtoupper(JukeboxTestDataSeeder::ROCK)], ['parentId' => JukeboxTestDataSeeder::ROCK, 'level' => 1]];
        yield 'Under the deepest one' => [['title' => 'Music', 'parentId' => JukeboxTestDataSeeder::HEAVY], ['level' => 3]];
        yield 'What the service computes is not written' => [
            ['title' => 'Music', 'slug' => 'hack', 'level' => 7, 'nbSong' => 9],
            ['slug' => 'music', 'level' => 0],
        ];
    }

    public static function provideRefusedCreations(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $unreadable = Response::HTTP_BAD_REQUEST;
        $misformatted = 'The input data is misformatted.';
        $taken = 'A jukebox category already has this title.';

        yield 'Without token' => [null, ['title' => 'Music'], Response::HTTP_UNAUTHORIZED];
        yield 'As member' => ['user_member', ['title' => 'Music'], Response::HTTP_FORBIDDEN];
        yield 'As moderator' => ['user_moder', ['title' => 'Music'], Response::HTTP_FORBIDDEN];
        yield 'As member, with a mistake' => ['user_member', ['title' => ''], Response::HTTP_FORBIDDEN];

        yield 'Without title' => ['user_admin', [], $invalid, 'title: This value should not be blank.'];
        yield 'Title null' => ['user_admin', ['title' => null], $unreadable, $misformatted];
        yield 'Title is a number' => ['user_admin', ['title' => 12], $unreadable, $misformatted];
        yield 'Title too short' => ['user_admin', ['title' => 'M'], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title too short without its spaces' => ['user_admin', ['title' => '  a '], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title made of spaces' => ['user_admin', ['title' => '   '], $invalid, 'title: This value should not be blank.'];
        yield 'Title too long' => ['user_admin', ['title' => str_repeat('é', 101)], $invalid, 'title: The title must be at most 100 characters long.'];
        yield 'Title without a letter or a digit' => ['user_admin', ['title' => '???'], $invalid, 'The title or name must contain at least one letter or digit.'];
        yield 'Title with a null character' => ['user_admin', ['title' => "Ab\0c"], $invalid, 'A text cannot contain control characters.'];
        yield 'Description empty' => ['user_admin', ['title' => 'Music', 'description' => ''], $invalid, 'description: The description must be at least 2 characters long.'];
        yield 'Description made of spaces' => ['user_admin', ['title' => 'Music', 'description' => '    '], $invalid, 'description: The description must be at least 2 characters long.'];
        yield 'Description too long' => ['user_admin', ['title' => 'Music', 'description' => str_repeat('é', 1001)], $invalid, 'description: The description must be at most 1000 characters long.'];
        yield 'Parent not a uuid' => ['user_admin', ['title' => 'Music', 'parentId' => 'nope'], $invalid, 'parentId: This value is not a valid UUID.'];
        yield 'Parent is a number' => ['user_admin', ['title' => 'Music', 'parentId' => 12], $unreadable, $misformatted];
        yield 'Parent is an address' => ['user_admin', ['title' => 'Music', 'parentId' => self::CATEGORIES . '/' . JukeboxTestDataSeeder::ROCK], $invalid, 'parentId: This value is not a valid UUID.'];
        yield 'Unknown parent' => ['user_admin', ['title' => 'Music', 'parentId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The parent category does not exist.'];
        yield 'An identifier is not chosen' => ['user_admin', ['id' => self::UNKNOWN, 'title' => 'Music'], $unreadable, 'Update is not allowed for this operation.'];

        // Le titre donne le slug : deux titres de même slug se disputent la même adresse, où qu'ils soient dans l'arbre.
        yield 'Title taken' => ['user_admin', ['title' => 'Jazz'], Response::HTTP_CONFLICT, $taken];
        yield 'Title taken, another case' => ['user_admin', ['title' => 'JAZZ'], Response::HTTP_CONFLICT, $taken];
        yield 'Title taken, accents and punctuation aside' => ['user_admin', ['title' => 'Jâzz !'], Response::HTTP_CONFLICT, $taken];
        yield 'Title taken in another branch' => ['user_admin', ['title' => 'Heavy', 'parentId' => JukeboxTestDataSeeder::JAZZ], Response::HTTP_CONFLICT, $taken];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCreations')]
    public function testARefusedCreation(?string $user, array $payload, int $code, ?string $message = null): void
    {
        $this->fails(Request::METHOD_POST, self::CATEGORIES, $code, ['json' => $payload], $user, $message);

        self::assertCount(4, $this->ok(Request::METHOD_GET, self::CATEGORIES));
    }

    public function testARefusedCreationReportsEveryMistakeAtOnce(): void
    {
        $response = $this->request(Request::METHOD_POST, self::CATEGORIES, ['json' => ['title' => 'a', 'description' => 'b', 'parentId' => 'c']] + $this->as('user_admin'));

        self::assertNotNull($response);
        self::assertSame(['title', 'description', 'parentId'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public static function provideFrenchRefusals(): Generator
    {
        yield 'Title taken' => [['title' => 'Jazz'], 'Une catégorie du jukebox porte déjà ce titre.'];
        yield 'Title too short' => [['title' => 'a'], 'title: Le titre doit contenir au moins 2 caractères.'];
        yield 'Unknown parent' => [['title' => 'Music', 'parentId' => self::UNKNOWN], "La catégorie parente n'existe pas."];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testARefusalSpeaksTheLanguageOfTheRequest(array $payload, string $message): void
    {
        $response = $this->request(Request::METHOD_POST, self::CATEGORIES, ['headers' => ['Accept-Language' => 'fr'], 'json' => $payload] + $this->as('user_admin'));

        self::assertNotNull($response);
        self::assertSame($message, $response->toArray(false)['detail']);
    }

    public static function provideUnreadableBodies(): Generator
    {
        yield 'Broken JSON' => ['application/json', '{', Response::HTTP_BAD_REQUEST];
        yield 'Empty' => ['application/json', '', Response::HTTP_BAD_REQUEST];
        yield 'Null' => ['application/json', 'null', Response::HTTP_BAD_REQUEST];
        yield 'Not JSON' => ['text/plain', 'title=Music', Response::HTTP_UNSUPPORTED_MEDIA_TYPE];
    }

    #[DataProvider('provideUnreadableBodies')]
    public function testAnUnreadableBodyIsRefused(string $type, string $body, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::CATEGORIES, $code, ['headers' => ['Content-Type' => $type], 'body' => $body], 'user_admin');
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $expected
     */
    #[DataProvider('provideCorrections')]
    public function testACorrectionChangesOnlyWhatItNames(array $payload, array $expected): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY));

        $after = $this->patchCategory(JukeboxTestDataSeeder::HEAVY, $payload);

        self::assertNotSame($before['updatedAt'], $after['updatedAt']);
        self::assertEquals($expected + $before, ['updatedAt' => $before['updatedAt']] + $after);
        self::assertSame($after, $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY)));
    }

    public static function provideCorrections(): Generator
    {
        yield 'Title' => [['title' => 'Pastel'], ['title' => 'Pastel', 'slug' => 'pastel']];
        yield 'Case of the title' => [['title' => 'HEAVY'], ['title' => 'HEAVY']];
        yield 'Longest texts, with spaces around' => [
            ['title' => ' ' . str_repeat('b', 100) . ' ', 'description' => ' ' . str_repeat('é', 1000) . "\n"],
            ['title' => str_repeat('b', 100), 'slug' => str_repeat('b', 100), 'description' => str_repeat('é', 1000)],
        ];
        yield 'Description' => [['description' => ' Soft '], ['description' => 'Soft']];
        yield 'Everything' => [
            ['title' => 'Pastel', 'description' => 'Soft', 'parentId' => strtoupper(JukeboxTestDataSeeder::JAZZ)],
            [
                'title' => 'Pastel',
                'slug' => 'pastel',
                'description' => 'Soft',
                'parentId' => JukeboxTestDataSeeder::JAZZ,
                'level' => 1,
                'ancestors' => [['id' => JukeboxTestDataSeeder::JAZZ, 'title' => 'Jazz', 'slug' => 'jazz']],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideCorrectionsWithoutEffect')]
    public function testACorrectionThatChangesNothingKeepsTheDate(array $payload): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY));

        self::assertSame($before, $this->patchCategory(JukeboxTestDataSeeder::HEAVY, $payload));
    }

    public static function provideCorrectionsWithoutEffect(): Generator
    {
        yield 'Nothing' => [[]];
        yield 'Title null' => [['title' => null]];
        yield 'Same values' => [['title' => ' Heavy ', 'description' => null, 'parentId' => strtoupper(JukeboxTestDataSeeder::METAL)]];
        yield 'What the service computes' => [['slug' => 'x', 'level' => 0, 'nbSong' => 50, 'nbSongTotal' => 50]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCorrections')]
    public function testARefusedCorrectionChangesNothing(array $payload, int $code, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, self::CATEGORIES);

        $this->fails(Request::METHOD_PATCH, $this->category(JukeboxTestDataSeeder::METAL), $code, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], 'user_admin', $message);

        self::assertSame($before, $this->ok(Request::METHOD_GET, self::CATEGORIES));
    }

    public static function provideRefusedCorrections(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $cycle = 'A category cannot be moved under itself or one of its subcategories.';

        yield 'Title empty' => [['title' => ''], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title made of spaces' => [['title' => '   '], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Title without a letter or a digit' => [['title' => '!!'], $invalid, 'The title or name must contain at least one letter or digit.'];
        yield 'Title is a number' => [['title' => 5], Response::HTTP_BAD_REQUEST, 'The input data is misformatted.'];
        yield 'Description empty' => [['description' => ''], $invalid, 'description: The description must be at least 2 characters long.'];
        yield 'Description made of spaces' => [['description' => '   '], $invalid, 'description: The description must be at least 2 characters long.'];
        yield 'Description too long' => [['description' => str_repeat('a', 1001)], $invalid, 'description: The description must be at most 1000 characters long.'];
        yield 'Parent is a number' => [['parentId' => 5], Response::HTTP_BAD_REQUEST, 'The input data is misformatted.'];
        yield 'Under itself' => [['parentId' => JukeboxTestDataSeeder::METAL], $invalid, $cycle];
        yield 'Under itself, in upper case' => [['parentId' => strtoupper(JukeboxTestDataSeeder::METAL)], $invalid, $cycle];
        yield 'Under its own child' => [['parentId' => JukeboxTestDataSeeder::HEAVY], $invalid, $cycle];

        // Une seule erreur annule toute la correction.
        yield 'The title does not change without the parent' => [['title' => 'New', 'parentId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The parent category does not exist.'];
        yield 'The parent does not change without the title' => [['title' => 'jazz', 'parentId' => null], Response::HTTP_CONFLICT, 'A jukebox category already has this title.'];
    }

    public static function provideRefusedCategoryRequests(): Generator
    {
        $rock = self::CATEGORIES . '/' . JukeboxTestDataSeeder::ROCK;
        $unknown = self::CATEGORIES . '/' . self::UNKNOWN;
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['title' => 'Xx']];

        yield 'Patch without token' => [Request::METHOD_PATCH, $rock, null, $patch, Response::HTTP_UNAUTHORIZED];
        yield 'Patch as member' => [Request::METHOD_PATCH, $rock, 'user_member', $patch, Response::HTTP_FORBIDDEN];
        yield 'Patch as moderator' => [Request::METHOD_PATCH, $rock, 'user_moder', $patch, Response::HTTP_FORBIDDEN];
        yield 'Patch unknown' => [Request::METHOD_PATCH, $unknown, 'user_admin', $patch, Response::HTTP_NOT_FOUND];
        yield 'Patch in plain JSON' => [Request::METHOD_PATCH, $rock, 'user_admin', ['json' => ['title' => 'Xx']], Response::HTTP_UNSUPPORTED_MEDIA_TYPE];
        yield 'Put' => [Request::METHOD_PUT, $rock, 'user_admin', ['json' => ['title' => 'Xx']], Response::HTTP_METHOD_NOT_ALLOWED];
        yield 'Delete without token' => [Request::METHOD_DELETE, $rock, null, [], Response::HTTP_UNAUTHORIZED];
        yield 'Delete as member' => [Request::METHOD_DELETE, $rock, 'user_member', [], Response::HTTP_FORBIDDEN];
        yield 'Delete unknown' => [Request::METHOD_DELETE, $unknown, 'user_admin', [], Response::HTTP_NOT_FOUND];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideRefusedCategoryRequests')]
    public function testARefusedCategoryRequest(string $method, string $url, ?string $user, array $options, int $code): void
    {
        $this->fails($method, $url, $code, $options, $user);

        self::assertSame('Rock', $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::ROCK))['title']);
    }

    /**
     * Dans les fiches voisines aussi. Le cache n'est pas prouvé ici : en test, chaque requête repart à vide.
     */
    public function testARenamedCategoryIsRenamedEverywhereAndFreesItsTitle(): void
    {
        $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY));
        $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::ROCK));

        $this->patchCategory(JukeboxTestDataSeeder::METAL, ['title' => 'Canvas']);

        self::assertSame(['Rock', 'Canvas'], array_column($this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY))['ancestors'], 'title'));
        self::assertSame(['canvas'], array_column($this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::ROCK))['children'], 'slug'));
        self::assertSame('Metal', $this->createCategory(['title' => 'Metal'])['title']);
    }

    public function testMovingABranchRecomputesItsPlace(): void
    {
        $moved = $this->patchCategory(JukeboxTestDataSeeder::METAL, ['parentId' => JukeboxTestDataSeeder::JAZZ]);

        self::assertSame([1, 2], [$moved['level'], $moved['nbSongTotal']]);
        self::assertSame(['Jazz'], array_column($moved['ancestors'], 'title'));

        $jazz = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ));
        $rock = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::ROCK));
        self::assertSame(2, $jazz['nbSongTotal']);
        self::assertSame(1, $rock['nbSongTotal']);

        $heavy = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY));
        self::assertSame(['Jazz', 'Metal'], array_column($heavy['ancestors'], 'title'));
    }

    public function testANullParentMovesTheCategoryToTheRootAndANullDescriptionRemovesIt(): void
    {
        $this->patchCategory(JukeboxTestDataSeeder::HEAVY, ['description' => 'Loud and fast.']);
        $patched = $this->patchCategory(JukeboxTestDataSeeder::HEAVY, ['title' => 'Heavy metal']);

        self::assertSame('Loud and fast.', $patched['description'], 'an absent field is left unchanged');
        self::assertSame(JukeboxTestDataSeeder::METAL, $patched['parentId']);

        $patched = $this->patchCategory(JukeboxTestDataSeeder::HEAVY, ['parentId' => null, 'description' => null]);

        self::assertSame(0, $patched['level']);
        self::assertArrayNotHasKey('parentId', $patched);
        self::assertArrayNotHasKey('description', $patched);
    }

    /**
     * `null` fait une racine ; une chaîne vide n'est pas un identifiant, pas plus qu'un UUID d'une
     * version que la pile n'emploie pas.
     */
    public function testAParentIsNamedByAnIdentifierOfThisService(): void
    {
        foreach (['' => 'This value should not be blank.', '01890a5d-ac96-774b-bcce-b302099a8057' => 'This value is not a valid UUID.'] as $parentId => $message) {
            $this->fails(Request::METHOD_POST, self::CATEGORIES, Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => ['title' => 'Brand new', 'parentId' => $parentId]], 'user_admin', 'parentId: ' . $message);
            $this->fails(Request::METHOD_PATCH, $this->category(JukeboxTestDataSeeder::JAZZ), Response::HTTP_UNPROCESSABLE_ENTITY, [
                'headers' => ['Content-Type' => self::MERGE_PATCH],
                'json' => ['parentId' => $parentId],
            ], 'user_admin', 'parentId: ' . $message);
        }
    }

    public function testACategoryCannotMoveUnderItsOwnBranch(): void
    {
        $this->fails(Request::METHOD_PATCH, $this->category(JukeboxTestDataSeeder::ROCK), Response::HTTP_UNPROCESSABLE_ENTITY, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['parentId' => JukeboxTestDataSeeder::HEAVY],
        ], 'user_admin', 'A category cannot be moved under itself or one of its subcategories.');
    }

    public function testOnlyAnEmptyCategoryIsDeleted(): void
    {
        $this->fails(Request::METHOD_DELETE, $this->category(JukeboxTestDataSeeder::METAL), Response::HTTP_CONFLICT, [], 'user_admin', 'A category with subcategories cannot be deleted.');
        $this->fails(Request::METHOD_DELETE, $this->category(JukeboxTestDataSeeder::HEAVY), Response::HTTP_CONFLICT, [], 'user_admin', 'A category with songs cannot be deleted.');
        $this->fails(Request::METHOD_DELETE, $this->category(JukeboxTestDataSeeder::JAZZ), Response::HTTP_FORBIDDEN, [], 'user_moder');

        $this->ok(Request::METHOD_DELETE, $this->category(JukeboxTestDataSeeder::JAZZ), [], 'user_admin', Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_DELETE, $this->category(JukeboxTestDataSeeder::JAZZ), Response::HTTP_NOT_FOUND, [], 'user_admin');
        self::assertSame(['Heavy', 'Metal', 'Rock'], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'title'));
    }

    /**
     * Le chemin que propose le refus : déplacer ce que la catégorie contient, puis la supprimer.
     */
    public function testAnEmptiedCategoryIsDeletedWithoutLosingItsFormerContent(): void
    {
        $this->patchSong(['categoryId' => JukeboxTestDataSeeder::JAZZ], JukeboxTestDataSeeder::ROCK_SONG);
        $this->patchCategory(JukeboxTestDataSeeder::METAL, ['parentId' => null]);

        $this->ok(Request::METHOD_DELETE, $this->category(JukeboxTestDataSeeder::ROCK), [], 'user_admin', Response::HTTP_NO_CONTENT);

        self::assertSame(['Heavy' => 2, 'Jazz' => 1, 'Metal' => 2], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'nbSongTotal', 'title'));
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::SONGS));
    }

    // ---- Morceaux : lecture ----

    public static function provideSongLists(): Generator
    {
        [$rock, $heavy, $last] = ['Highway Star', 'Painkiller', 'Breaking the Law'];
        $all = [$last, $heavy, $rock];
        $inRock = ['category' => JukeboxTestDataSeeder::ROCK];

        yield 'Every song, newest first' => [[], $all];
        yield 'Directly in Rock' => [$inRock, [$rock]];
        yield 'In the branch of Rock' => [$inRock + ['includeSubcategories' => 'true'], $all];
        yield 'In the branch of Rock, written 1' => [$inRock + ['includeSubcategories' => '1'], $all];
        yield 'Without the branch of Rock' => [$inRock + ['includeSubcategories' => 'false'], [$rock]];
        yield 'Unreadable branch' => [$inRock + ['includeSubcategories' => 'maybe'], [$rock]];
        yield 'Directly in Metal' => [['category' => JukeboxTestDataSeeder::METAL], []];
        yield 'In the branch of Metal' => [['category' => strtoupper(JukeboxTestDataSeeder::METAL), 'includeSubcategories' => 'true'], [$last, $heavy]];
        yield 'Unknown category' => [['category' => self::UNKNOWN], []];
        yield 'Branch of an unknown category' => [['category' => self::UNKNOWN, 'includeSubcategories' => 'true'], []];
        yield 'A branch without a category' => [['includeSubcategories' => 'true'], $all];
        yield 'Empty category' => [['category' => ''], $all];

        yield 'By title' => [['q' => ' KÎLLER '], [$heavy]];
        yield 'By title, in another category' => [['q' => 'killer'] + $inRock, []];
        yield 'By title, in a branch' => [['q' => 'law', 'includeSubcategories' => 'true'] + $inRock, [$last]];
        yield 'The category is not searched' => [['q' => 'rock'], []];
        yield 'Search for a percent sign' => [['q' => '%'], []];
        yield 'Search for an underscore' => [['q' => '_'], []];
        yield 'Search that is not UTF-8' => [['q' => "\xFF"], $all];
        yield 'Search given as a list' => [['q' => ['law']], $all];

        yield 'Oldest first' => [['order' => ['createdAt' => 'asc']], [$rock, $heavy, $last]];
        yield 'Sorted by title' => [['order' => ['title' => 'asc']], [$last, $rock, $heavy]];
        yield 'Sorted by title, backwards' => [['order' => ['title' => 'desc']], [$heavy, $rock, $last]];
        // Ex aequo (les deux morceaux de Heavy) : l'identifiant départage.
        yield 'By category title' => [['order' => ['category.title' => 'desc']], [$rock, $heavy, $last]];
        yield 'By category, then by title' => [['order' => ['category.title' => 'asc', 'title' => 'asc']], [$last, $heavy, $rock]];
        yield 'Unknown field' => [['order' => ['weight' => 'asc']], $all];
        yield 'Unknown direction' => [['order' => ['title' => 'sideways']], $all];

        yield 'Second page' => [['page' => 2, 'itemsPerPage' => 2], [$rock], 3, 2];
        yield 'Second page of a search' => [['q' => 'a', 'page' => 2, 'itemsPerPage' => 1], [$heavy], 3, 3];
        yield 'Beyond the last page' => [['page' => 99], [], 3, 1];
        yield 'More than the maximum per page' => [['itemsPerPage' => 1000], $all];
        yield 'Unreadable page and size' => [['page' => 'abc', 'itemsPerPage' => '-1'], $all];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expected
     */
    #[DataProvider('provideSongLists')]
    public function testTheSongListFiltersAndSorts(array $query, array $expected, ?int $total = null, ?int $pages = null): void
    {
        self::assertSame($expected, array_column($this->page(self::SONGS, $query, $total ?? count($expected), $pages), 'title'));
    }

    public function testASongTitleIsSortedWithoutItsCaseNorItsAccents(): void
    {
        $this->patchSong(['title' => 'Zoo'], JukeboxTestDataSeeder::ROCK_SONG);
        $this->patchSong(['title' => 'zebra']);
        $this->patchSong(['title' => 'Éclair'], JukeboxTestDataSeeder::HEAVY_LAST_SONG);

        foreach (['asc' => ['Éclair', 'zebra', 'Zoo'], 'desc' => ['Zoo', 'zebra', 'Éclair']] as $direction => $sorted) {
            self::assertSame($sorted, array_column($this->ok(Request::METHOD_GET, self::SONGS, ['query' => ['order' => ['title' => $direction]]]), 'title'));
        }
    }

    public function testTheSongListShowsWhatThePlayerNeeds(): void
    {
        $this->countListen(JukeboxTestDataSeeder::HEAVY_SONG);

        $songs = $this->ok(Request::METHOD_GET, self::SONGS, ['query' => ['order' => ['nbListen' => 'desc', 'createdAt' => 'asc']]]);

        self::assertSame(['Painkiller', 'Highway Star', 'Breaking the Law'], array_column($songs, 'title'));
        self::assertSame([1, 0, 0], array_column($songs, 'nbListen'));
        self::assertSame(['id', 'categoryId', 'title', 'songUrl', 'duration', 'msDuration', 'weight', 'nbListen', 'createdAt'], array_keys($songs[0]));
    }

    /**
     * Ni page, ni tri, ni recherche : le lecteur reçoit la catégorie entière.
     */
    public function testAVisitorReadsEverySongOfACategoryTheMostPlayedFirst(): void
    {
        $url = $this->category(strtoupper(JukeboxTestDataSeeder::HEAVY)) . '/songs';
        self::assertSame(['Painkiller', 'Breaking the Law'], array_column($this->ok(Request::METHOD_GET, $url), 'title'));

        $this->countListen(JukeboxTestDataSeeder::HEAVY_LAST_SONG);
        $songs = $this->ok(Request::METHOD_GET, $url, ['query' => ['itemsPerPage' => 1, 'page' => 5, 'q' => 'absent', 'order' => ['title' => 'desc']]]);

        self::assertSame(['Breaking the Law', 'Painkiller'], array_column($songs, 'title'));
        self::assertSame([1, 0], array_column($songs, 'nbListen'));
        self::assertSame([], $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::METAL) . '/songs'), 'the songs of the subcategories are not listed');
    }

    public function testTheSongsOfAnUnknownCategoryAreNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->category(self::UNKNOWN) . '/songs', Response::HTTP_NOT_FOUND);
    }

    public function testAVisitorReadsASong(): void
    {
        $song = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        self::assertSame('Painkiller', $song['title']);
        self::assertSame('/uploads/audio/community/jukebox/' . JukeboxTestDataSeeder::HEAVY_SONG_FILE, $song['songUrl']);
        self::assertSame(['03:58', 238837, 3821446, 0], [$song['duration'], $song['msDuration'], $song['weight'], $song['nbListen']]);
    }

    public function testAnUnknownSongIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->song(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::SONGS . '?category=not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'category: This value is not a valid UUID.');
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '?parent=not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'parent: This value is not a valid UUID.');
        self::assertCount(4, $this->ok(Request::METHOD_GET, self::CATEGORIES . '?parent='));
    }

    // ---- Morceaux : écriture ----

    public function testTheAdministratorUploadsASongAndTheCategoryCountsIt(): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ]), 'user_admin', Response::HTTP_CREATED);

        self::assertSame(JukeboxTestDataSeeder::JAZZ, $uploaded['categoryId']);
        self::assertSame(0, $uploaded['nbListen']);
        self::assertSame('00:02', $uploaded['duration']);
        self::assertEqualsWithDelta(2610, $uploaded['msDuration'], 10);
        self::assertSame(41700, $uploaded['weight']);
        self::assertMatchesRegularExpression('#^/uploads/audio/community/jukebox/[a-z0-9]{32}\.mp3$#', $uploaded['songUrl']);
        self::assertTrue(InMemorySongAudioStorage::has(basename($uploaded['songUrl'])));

        $jazz = $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ));
        self::assertSame([1, 1], [$jazz['nbSong'], $jazz['nbSongTotal']]);
    }

    public static function provideTitleSources(): Generator
    {
        yield 'The given title' => [['title' => 'Kiss You'], ['TIT2' => 'Get Wild', 'TPE1' => 'TM Network'], 'Kiss You'];
        yield 'A blank title falls back to the tags' => [['title' => ' '], ['TIT2' => 'Get Wild', 'TPE1' => 'TM Network'], 'TM Network - Get Wild'];
        yield 'The ID3 tags' => [[], ['TIT2' => 'Get Wild', 'TPE1' => 'TM Network'], 'TM Network - Get Wild'];
        yield 'The file name' => [[], [], 'Get Wild'];
    }

    /**
     * @param array<string, string> $parameters
     * @param array<string, string> $tags
     */
    #[DataProvider('provideTitleSources')]
    public function testTheTitleComesFromTheFormThenTheTagsThenTheFileName(array $parameters, array $tags, string $title): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ] + $parameters, self::mp3($tags)), 'user_admin', Response::HTTP_CREATED);

        self::assertSame($title, $uploaded['title']);
    }

    public static function provideTitles(): Generator
    {
        $longest = str_repeat('é', 255);

        yield 'Shortest' => ['Ab', 'Ab'];
        yield 'Longest' => [$longest, $longest];
        yield 'Spaces around' => ['  Kiss You ', 'Kiss You'];
        yield 'Punctuation only' => ['???', '???'];
        yield 'Another alphabet' => ['東京', '東京'];
    }

    #[DataProvider('provideTitles')]
    public function testAGivenTitleIsKeptAsItIs(string $title, string $expected): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ, 'title' => $title]), 'user_admin', Response::HTTP_CREATED);

        self::assertSame($expected, $uploaded['title']);
        self::assertSame($expected, $this->patchSong(['title' => $title])['title'], 'the same rules apply when the song is renamed');
        self::assertSame($expected, $this->ok(Request::METHOD_GET, $this->song($uploaded['id']))['title']);
    }

    public static function provideTaggedFiles(): Generator
    {
        yield 'Without artist' => ['Name.mp3', ['TIT2' => 'Get Wild'], 'Get Wild'];
        yield 'Short title with its artist' => ['Name.mp3', ['TIT2' => 'X', 'TPE1' => 'Yo'], 'Yo - X'];
        yield 'Artist only' => ['Name.mp3', ['TPE1' => 'TM Network'], 'Name'];
        yield 'Empty title' => ['Name.mp3', ['TIT2' => '  '], 'Name'];
        yield 'Old encoding' => ['Name.mp3', ['TIT2' => "Caf\xE9"], 'Café'];
        // Un tag qui ne convient pas est ignoré : l'administrateur ne l'a pas saisi.
        yield 'Tag too short' => ['Name.mp3', ['TIT2' => 'X'], 'Name'];
        yield 'Tag too long' => ['Name.mp3', ['TIT2' => str_repeat('a', 200), 'TPE1' => str_repeat('b', 200)], 'Name'];
        yield 'Tag with a control character' => ['Name.mp3', ['TIT2' => "Get\x07Wild"], 'Name'];
        yield 'Tag that is not UTF-8' => ['Name.mp3', ['TIT2' => "\x03Caf\xE9"], 'Name'];
        yield 'File name with accents' => ['Éclair.mp3', [], 'Éclair'];
        yield 'File name with several dots' => ['Été.v2.mp3', [], 'Été.v2'];
        yield 'File name with a path' => ['..\\music\\Song.mp3', [], 'Song'];
        yield 'File name with another extension' => ['shell.php', [], 'shell'];
    }

    /**
     * L'extension annoncée ne compte pas : le fichier est toujours rangé en `.mp3`, sous un nom aléatoire.
     *
     * @param array<string, string> $tags
     */
    #[DataProvider('provideTaggedFiles')]
    public function testAMissingTitleIsReadInTheFile(string $name, array $tags, string $expected): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ], self::mp3($tags), $name, 'text/plain'), 'user_admin', Response::HTTP_CREATED);

        self::assertSame($expected, $uploaded['title']);
        self::assertMatchesRegularExpression('#/[a-z0-9]{32}\.mp3$#', $uploaded['songUrl']);
    }

    public static function provideUnusableFileNames(): Generator
    {
        yield 'Too short' => ['A.mp3'];
        yield 'Extension only' => ['.mp3'];
        yield 'Too long' => [str_repeat('é', 256) . '.mp3'];
        yield 'Not UTF-8' => ["Caf\xE9.mp3"];
        yield 'Control character' => ["Get\x07Wild.mp3"];
    }

    #[DataProvider('provideUnusableFileNames')]
    public function testAFileWithoutAnyUsableTitleAsksForOne(string $name): void
    {
        $upload = $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ], self::mp3(['TIT2' => 'X']), $name);

        $this->fails(Request::METHOD_POST, self::SONGS, Response::HTTP_UNPROCESSABLE_ENTITY, $upload, 'user_admin', 'The file gives no usable title: please enter one.');
        self::assertSame(0, InMemorySongAudioStorage::count(), 'a refused upload leaves nothing in the bucket');
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::SONGS));
    }

    public static function provideRefusedUploads(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $unreadable = Response::HTTP_BAD_REQUEST;
        $inJazz = ['categoryId' => JukeboxTestDataSeeder::JAZZ];

        yield 'Without token' => [null, $inJazz, Response::HTTP_UNAUTHORIZED];
        yield 'As member' => ['user_member', $inJazz, Response::HTTP_FORBIDDEN];
        yield 'As moderator' => ['user_moder', $inJazz, Response::HTTP_FORBIDDEN];
        yield 'Title too short' => ['user_admin', $inJazz + ['title' => 'A'], $invalid, 'The song title must be at least 2 characters long.'];
        yield 'Title too long' => ['user_admin', $inJazz + ['title' => str_repeat('é', 256)], $invalid, 'The song title must be at most 255 characters long.'];
        yield 'Title with a control character' => ['user_admin', $inJazz + ['title' => "Ab\0c"], $invalid, 'A text cannot contain control characters.'];
        yield 'Title that is not UTF-8' => ['user_admin', $inJazz + ['title' => "Caf\xE9"], $invalid, 'A text must be encoded in UTF-8.'];
        yield 'Several titles' => ['user_admin', $inJazz + ['title' => ['Ab']], $unreadable, 'The input data is misformatted.'];
        yield 'Without category' => ['user_admin', [], $invalid, 'categoryId: Please choose a category.'];
        yield 'Empty category' => ['user_admin', ['categoryId' => ''], $invalid, 'categoryId: Please choose a category.'];
        yield 'Category not a uuid' => ['user_admin', ['categoryId' => 'nope'], $invalid, 'categoryId: This value is not a valid UUID.'];
        yield 'Several categories' => ['user_admin', ['categoryId' => [JukeboxTestDataSeeder::JAZZ]], $unreadable, 'The input data is misformatted.'];
        yield 'Unknown category' => ['user_admin', ['categoryId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The category does not exist.'];
        yield 'An identifier is not chosen' => ['user_admin', $inJazz + ['id' => self::UNKNOWN], $unreadable, 'Update is not allowed for this operation.'];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('provideRefusedUploads')]
    public function testARefusedUpload(?string $user, array $parameters, int $code, ?string $message = null): void
    {
        $this->fails(Request::METHOD_POST, self::SONGS, $code, $this->upload($parameters), $user, $message);

        self::assertSame(0, InMemorySongAudioStorage::count(), 'a refused upload leaves nothing in the bucket');
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::SONGS));
        self::assertSame(0, $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ))['nbSong']);
    }

    public static function provideRefusedFiles(): Generator
    {
        $notMp3 = 'Please upload a valid audio file (MP3).';

        yield 'Not an MP3' => ['not an mp3', $notMp3];
        yield 'Empty file' => ['', 'Please upload an audio file.'];
        yield 'Image' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/wcAAwAB/8z9R5UAAAAASUVORK5CYII=', true), $notMp3];
        yield 'Another audio format' => ['RIFF' . pack('V', 8036) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8) . 'data' . pack('V', 8000) . str_repeat("\x80", 8000), $notMp3];
        yield 'A script before the sound' => ['<?php echo 1; ?>' . self::mp3(), $notMp3];
        yield 'Tags without any sound' => [substr(self::mp3(['TIT2' => 'Get Wild']), 0, 29), $notMp3];
        yield 'Too heavy' => [str_pad(self::mp3(), 10485761, "\0"), 'The audio file must be at most 10485760 bytes.'];
    }

    /**
     * Le même fichier est refusé au dépôt et au remplacement, où le morceau garde le sien.
     */
    #[DataProvider('provideRefusedFiles')]
    public function testARefusedFileIsNeverStored(string $contents, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        $this->fails(Request::METHOD_POST, self::SONGS, Response::HTTP_UNPROCESSABLE_ENTITY, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ], $contents), 'user_admin', $message);
        $this->fails(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', Response::HTTP_UNPROCESSABLE_ENTITY, $this->upload([], $contents), 'user_admin', $message);

        self::assertSame(0, InMemorySongAudioStorage::count());
        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG)));
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::SONGS));
    }

    public function testAnUploadWithoutAFileReportsEveryMistakeAtOnce(): void
    {
        $multipart = ['headers' => ['Content-Type' => 'multipart/form-data']];
        $french = ['headers' => ['Accept-Language' => 'fr'] + $multipart['headers']];

        $this->fails(Request::METHOD_POST, self::SONGS, Response::HTTP_UNPROCESSABLE_ENTITY, $multipart, 'user_admin', "songFile: Please upload an audio file.\ncategoryId: Please choose a category.");
        $this->fails(Request::METHOD_POST, self::SONGS, Response::HTTP_UNPROCESSABLE_ENTITY, $french, 'user_admin', "songFile: Veuillez envoyer un fichier audio.\ncategoryId: Veuillez choisir une catégorie.");
        $this->fails(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', Response::HTTP_UNPROCESSABLE_ENTITY, $multipart, 'user_admin', 'songFile: Please upload an audio file.');
        $this->fails(Request::METHOD_POST, self::SONGS, Response::HTTP_BAD_REQUEST, $multipart + ['extra' => ['parameters' => ['categoryId' => JukeboxTestDataSeeder::JAZZ, 'songFile' => 'song.mp3']]], 'user_admin', 'The input data is misformatted.');
        $this->fails(Request::METHOD_POST, self::SONGS, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['json' => ['categoryId' => JukeboxTestDataSeeder::JAZZ]], 'user_admin');
    }

    /**
     * Durée et poids sont lus dans le fichier : ce que le client écrit à côté est ignoré.
     */
    public function testAnUploadAcceptsTheHeaviestFileAndMeasuresItItself(): void
    {
        $contents = str_pad(str_repeat(self::mp3(), 251), 10485760, "\0");
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => strtoupper(JukeboxTestDataSeeder::JAZZ), 'nbListen' => '9', 'msDuration' => '1', 'weight' => '1'], $contents), 'user_admin', Response::HTTP_CREATED);

        self::assertSame([JukeboxTestDataSeeder::JAZZ, 10485760, 0], [$uploaded['categoryId'], $uploaded['weight'], $uploaded['nbListen']]);
        self::assertMatchesRegularExpression('/^10:\d{2}$/', $uploaded['duration']);
        self::assertSame($uploaded, $this->ok(Request::METHOD_GET, $this->song($uploaded['id'])));
        self::assertSame($uploaded['id'], $this->ok(Request::METHOD_GET, self::SONGS)[0]['id'], 'the newest comes first');
    }

    public function testTheAdministratorReplacesTheFileKeepsTheTitleAndTheOldFileIsRemoved(): void
    {
        $this->countListen(JukeboxTestDataSeeder::HEAVY_SONG);
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        // Un titre ou une catégorie joints au fichier ne comptent pas : c'est l'affaire du PATCH.
        $first = $this->ok(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', $this->upload(['title' => 'Other', 'categoryId' => JukeboxTestDataSeeder::JAZZ], self::mp3(['TIT2' => 'Get Wild'])), 'user_admin');
        $second = $this->ok(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', $this->upload(), 'user_admin');

        self::assertSame('Painkiller', $first['title'], 'the tags of a replacement file do not rename the song');
        self::assertSame(['00:02', 41700], [$second['duration'], $second['weight']]);
        foreach (['id', 'categoryId', 'title', 'nbListen', 'createdAt'] as $kept) {
            self::assertSame($before[$kept], $second[$kept]);
        }
        self::assertNotSame($before['updatedAt'], $second['updatedAt']);
        self::assertSame($second, $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG)));
        self::assertNotSame($first['songUrl'], $second['songUrl']);
        self::assertFalse(InMemorySongAudioStorage::has(basename($first['songUrl'])));
        self::assertTrue(InMemorySongAudioStorage::has(basename($second['songUrl'])));
    }

    public function testReplacingTheFileOfAnUnknownSongStoresNothing(): void
    {
        $this->fails(Request::METHOD_POST, $this->song(self::UNKNOWN) . '/audio', Response::HTTP_NOT_FOUND, $this->upload(), 'user_admin', 'Jukebox song not found.');

        self::assertSame(0, InMemorySongAudioStorage::count());
    }

    public static function provideAdministratorEdits(): Generator
    {
        yield 'Replace the file' => [Request::METHOD_POST, '/audio'];
        yield 'Rename' => [Request::METHOD_PATCH, ''];
        yield 'Delete' => [Request::METHOD_DELETE, ''];
    }

    #[DataProvider('provideAdministratorEdits')]
    public function testOnlyTheAdministratorEditsASong(string $method, string $suffix): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        foreach (['user_moder' => Response::HTTP_FORBIDDEN, 'user_member' => Response::HTTP_FORBIDDEN, '' => Response::HTTP_UNAUTHORIZED] as $user => $code) {
            $options = match ($method) {
                Request::METHOD_POST => $this->upload(),
                Request::METHOD_PATCH => ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['title' => 'Mine now']],
                default => [],
            };

            $this->fails($method, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . $suffix, $code, $options, '' === $user ? null : $user);
        }

        self::assertSame(0, InMemorySongAudioStorage::count(), 'a refused replacement leaves nothing in the bucket');
        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG)));
    }

    public function testRenamingAndMovingASongMovesOneUnitBetweenTheCounters(): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        $patched = $this->patchSong(['title' => '  Painkiller (live)  ', 'categoryId' => strtoupper(JukeboxTestDataSeeder::JAZZ), 'nbListen' => 9, 'weight' => 1, 'songUrl' => 'x']);

        self::assertNotSame($before['updatedAt'], $patched['updatedAt']);
        self::assertSame(
            ['categoryId' => JukeboxTestDataSeeder::JAZZ, 'title' => 'Painkiller (live)', 'updatedAt' => $patched['updatedAt']],
            array_diff_assoc($patched, $before),
        );
        self::assertSame([[1, 1], [1, 1], [0, 1], [1, 2]], $this->counters());
        self::assertSame($patched, $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG)));
        self::assertSame(['Painkiller (live)'], array_column($this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ) . '/songs'), 'title'));

        $renamed = $this->patchSong(['title' => 'Painkiller']);
        self::assertSame(JukeboxTestDataSeeder::JAZZ, $renamed['categoryId'], 'an absent field is left unchanged');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('providePatchesWithoutEffect')]
    public function testAPatchThatChangesNothingKeepsTheDate(array $payload): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        self::assertSame($before, $this->patchSong($payload));
        self::assertSame([[2, 2], [0, 0], [0, 2], [1, 3]], $this->counters());
    }

    public static function providePatchesWithoutEffect(): Generator
    {
        yield 'Nothing' => [[]];
        yield 'Null' => [['title' => null, 'categoryId' => null]];
        yield 'Same values' => [['title' => ' Painkiller ', 'categoryId' => strtoupper(JukeboxTestDataSeeder::HEAVY)]];
        yield 'What the service computes' => [['nbListen' => 5, 'duration' => '99:99', 'songUrl' => 'x']];
    }

    public static function provideRefusedPatches(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $unreadable = Response::HTTP_BAD_REQUEST;

        yield 'Title empty' => [['title' => ''], $invalid, 'The song title cannot be empty.'];
        yield 'Title made of spaces' => [['title' => '  '], $invalid, 'The song title cannot be empty.'];
        yield 'Title too short' => [['title' => 'A'], $invalid, 'The song title must be at least 2 characters long.'];
        yield 'Title too long' => [['title' => str_repeat('é', 256)], $invalid, 'The song title must be at most 255 characters long.'];
        yield 'Title is a number' => [['title' => 5], $unreadable, 'The input data is misformatted.'];
        yield 'Title with a null character' => [['title' => "A\0b"], $invalid, 'A text cannot contain control characters.'];
        yield 'Category empty' => [['categoryId' => ''], $invalid, 'categoryId: This value should not be blank.'];
        yield 'Category not a uuid' => [['categoryId' => 'nope'], $invalid, 'categoryId: This value is not a valid UUID.'];
        yield 'Category is a number' => [['categoryId' => 5], $unreadable, 'The input data is misformatted.'];

        // Une seule erreur annule toute la correction.
        yield 'The title does not change without the category' => [['title' => 'New', 'categoryId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The category does not exist.'];
        yield 'The category does not change without the title' => [['title' => 'A', 'categoryId' => JukeboxTestDataSeeder::JAZZ], $invalid, 'The song title must be at least 2 characters long.'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedPatches')]
    public function testARefusedPatchChangesNothing(array $payload, int $code, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        $this->fails(Request::METHOD_PATCH, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), $code, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], 'user_admin', $message);

        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG)));
        self::assertSame([[2, 2], [0, 0], [0, 2], [1, 3]], $this->counters());
    }

    public function testAPatchNeedsAKnownSongAndAReadableBody(): void
    {
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH]];
        $song = $this->song(JukeboxTestDataSeeder::HEAVY_SONG);

        $this->fails(Request::METHOD_PATCH, $this->song(self::UNKNOWN), Response::HTTP_NOT_FOUND, $patch + ['json' => ['title' => 'New']], 'user_admin', 'Jukebox song not found.');
        $this->fails(Request::METHOD_PATCH, $song, Response::HTTP_BAD_REQUEST, $patch + ['body' => '{'], 'user_admin');
        $this->fails(Request::METHOD_PATCH, $song, Response::HTTP_BAD_REQUEST, $patch + ['body' => 'null'], 'user_admin');
        $this->fails(Request::METHOD_PATCH, $song, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['json' => ['title' => 'New']], 'user_admin');
        $this->fails(Request::METHOD_PUT, $song, Response::HTTP_METHOD_NOT_ALLOWED, ['json' => ['title' => 'New']], 'user_admin');
    }

    public function testTheAdministratorDeletesTheSongAndItsFile(): void
    {
        $replaced = $this->ok(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', $this->upload(), 'user_admin');

        $this->ok(Request::METHOD_DELETE, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), [], 'user_admin', Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemorySongAudioStorage::has(basename($replaced['songUrl'])));
        $this->fails(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), Response::HTTP_NOT_FOUND);
        self::assertSame([[1, 1], [0, 0], [0, 1], [1, 2]], $this->counters());
        $this->fails(Request::METHOD_DELETE, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), Response::HTTP_NOT_FOUND, [], 'user_admin', 'Jukebox song not found.');
    }

    /**
     * Chaque appel compte une écoute et une seule, quoi que dise le corps, et ne passe pas pour une
     * correction du morceau.
     */
    public function testAVisitorCountsAListen(): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));

        $this->countListen(JukeboxTestDataSeeder::HEAVY_SONG);
        $this->countListen(strtoupper(JukeboxTestDataSeeder::HEAVY_SONG), '{"nbListen":500}');
        $this->countListen(JukeboxTestDataSeeder::HEAVY_SONG, '{');

        self::assertSame(['nbListen' => 3] + $before, ['nbListen' => 3] + $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG)));
        self::assertSame([0, 3, 0], array_column($this->ok(Request::METHOD_GET, self::SONGS), 'nbListen'), 'the other songs are not counted');
    }

    public static function provideRefusedListens(): Generator
    {
        $song = self::SONGS . '/' . JukeboxTestDataSeeder::HEAVY_SONG . '/increment';

        yield 'Unknown song' => [Request::METHOD_PATCH, self::SONGS . '/' . self::UNKNOWN . '/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Identifier of a category' => [Request::METHOD_PATCH, self::SONGS . '/' . JukeboxTestDataSeeder::HEAVY . '/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Not an identifier' => [Request::METHOD_PATCH, self::SONGS . '/heavy/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Invalid token' => [Request::METHOD_PATCH, $song, ['auth_bearer' => 'x.y.z'], Response::HTTP_UNAUTHORIZED];
        yield 'By a link' => [Request::METHOD_GET, $song, [], Response::HTTP_METHOD_NOT_ALLOWED];
        yield 'By POST' => [Request::METHOD_POST, $song, ['json' => []], Response::HTTP_METHOD_NOT_ALLOWED];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideRefusedListens')]
    public function testARefusedListenCountsNothing(string $method, string $url, array $options, int $code): void
    {
        $this->fails($method, $url, $code, $options + ['headers' => ['Content-Type' => self::MERGE_PATCH]]);

        self::assertSame([0, 0, 0], array_column($this->ok(Request::METHOD_GET, self::SONGS), 'nbListen'));
    }

    // ---- Outils ----

    /**
     * @param array<string, mixed> $query
     *
     * @return array<mixed>
     */
    private function page(string $url, array $query, int $total, ?int $pages): array
    {
        $response = $this->request(Request::METHOD_GET, $url, ['query' => $query]);
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));
        self::assertSame((string) $total, $response->getHeaders()['x-total-count'][0]);
        self::assertSame((string) ($pages ?? min(1, $total)), $response->getHeaders()['x-total-pages'][0]);

        return $response->toArray();
    }

    /**
     * @return list<array{mixed, mixed}> morceaux directs et de la branche, de Heavy, Jazz, Metal et Rock
     */
    private function counters(): array
    {
        return array_map(
            static fn (array $category): array => [$category['nbSong'], $category['nbSongTotal']],
            $this->ok(Request::METHOD_GET, self::CATEGORIES),
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function createCategory(array $payload): array
    {
        return $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => $payload], 'user_admin', Response::HTTP_CREATED);
    }

    private function countListen(string $id, string $body = '{}'): void
    {
        $this->ok(Request::METHOD_PATCH, $this->song($id) . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH], 'body' => $body], null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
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
            self::assertStringContainsString($message, (string) $response->toArray(false)['detail']);
        }
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function patchCategory(string $id, array $payload): array
    {
        return $this->ok(Request::METHOD_PATCH, $this->category($id), [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], 'user_admin');
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function patchSong(array $payload, string $id = JukeboxTestDataSeeder::HEAVY_SONG): array
    {
        return $this->ok(Request::METHOD_PATCH, $this->song($id), [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], 'user_admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function upload(array $parameters = [], ?string $contents = null, string $name = 'Get Wild.mp3', string $mimeType = 'audio/mpeg'): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => [
                'parameters' => $parameters,
                'files' => ['songFile' => new UploadedFile($this->tempFile($contents ?? self::mp3()), $name, $mimeType, null, true)],
            ],
        ];
    }

    /**
     * Un MP3 lisible par getID3 : 100 trames MPEG-1 Layer III silencieuses (≈ 2,6 s), précédées au
     * besoin d'un tag ID3v2.3 (trames texte, identifiant → valeur en ISO-8859-1, ou en UTF-8 précédée
     * de `\x03`, l'octet qui l'annonce).
     *
     * @param array<string, string> $tags
     */
    private static function mp3(array $tags = []): string
    {
        $tag = '';

        if ([] !== $tags) {
            $body = '';
            foreach ($tags as $id => $value) {
                $body .= $id . pack('N', strlen(ltrim($value, "\x03")) + 1) . "\x00\x00" . (str_starts_with($value, "\x03") ? $value : "\x00" . $value);
            }

            $size = strlen($body);
            $tag = "ID3\x03\x00\x00" . chr(($size >> 21) & 0x7F) . chr(($size >> 14) & 0x7F) . chr(($size >> 7) & 0x7F) . chr($size & 0x7F) . $body;
        }

        return $tag . str_repeat("\xFF\xFB\x90\x00" . str_repeat("\x00", 413), 100);
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'jukebox-api-');

        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function category(string $id): string
    {
        return self::CATEGORIES . '/' . $id;
    }

    private function song(string $id): string
    {
        return self::SONGS . '/' . $id;
    }
}
