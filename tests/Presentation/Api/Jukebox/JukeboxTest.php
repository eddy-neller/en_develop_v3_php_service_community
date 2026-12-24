<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Jukebox;

use App\Application\Jukebox\Port\CategoryRepositoryInterface;
use App\Application\Jukebox\Port\SongRepositoryInterface;
use App\Application\Jukebox\UseCase\Command\ForgetJukeboxSongOwner\ForgetJukeboxSongOwnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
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
 * `user_moder` a déposé les morceaux du jeu de données (`JukeboxTestDataSeeder`), `user_moder_1`
 * est un autre modérateur. Le stockage est en mémoire, mais le MP3 est lu par le vrai getID3 : les
 * fichiers envoyés sont de vrais MP3, fabriqués par `mp3()`.
 */
final class JukeboxTest extends BaseTest
{
    private const string CATEGORIES = self::URL_API . 'community/jukebox/categories';

    private const string SONGS = self::URL_API . 'community/jukebox/songs';

    private const string UNKNOWN = '1a2b3c4d-0099-4a00-8000-000000000099';

    private const string AUTHOR = 'user_moder';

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

        new JukeboxTestDataSeeder($categories, $songs, $transactional)->seed($this->userIdOf(self::AUTHOR));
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
        yield 'Every category, by title' => [[], ['Heavy', 'Jazz', 'Metal', 'Rock']];
        yield 'Roots' => [['level' => 0], ['Jazz', 'Rock']];
        yield 'Children of Rock' => [['parent' => JukeboxTestDataSeeder::ROCK], ['Metal']];
        // Ex aequo (Metal et Heavy, deux morceaux chacune) : l'identifiant départage.
        yield 'By branch total' => [['order' => ['nbSongTotal' => 'desc']], ['Rock', 'Metal', 'Heavy', 'Jazz']];
        yield 'Deepest first' => [['order' => ['level' => 'desc']], ['Heavy', 'Metal', 'Rock', 'Jazz']];
        yield 'By title' => [['q' => 'HEA'], ['Heavy']];
        yield 'Paginated' => [['itemsPerPage' => 3, 'page' => 2], ['Rock']];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $titles
     */
    #[DataProvider('provideCategoryLists')]
    public function testTheCategoryListFiltersAndSorts(array $query, array $titles): void
    {
        $list = $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query]);

        self::assertSame($titles, array_column($list, 'title'));
        self::assertArrayHasKey('hasChildren', $list[0]);
        self::assertArrayHasKey('nbChildren', $list[0]);
        self::assertArrayNotHasKey('ancestors', $list[0]);
        self::assertArrayNotHasKey('description', $list[0]);
    }

    public function testAnUnknownCategoryIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->category(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/not-a-uuid', Response::HTTP_NOT_FOUND);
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
        self::assertSame(['Heavy', 'Thrash'], array_column($metal['children'], 'title'), 'the cached category is purged');
    }

    public static function provideRefusedCreations(): Generator
    {
        yield 'Without token' => [null, ['title' => 'Blues'], Response::HTTP_UNAUTHORIZED];
        yield 'As moderator' => ['user_moder', ['title' => 'Blues'], Response::HTTP_FORBIDDEN];
        yield 'Title too short' => ['user_admin', ['title' => 'B'], Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Parent not a uuid' => ['user_admin', ['title' => 'Blues', 'parentId' => 'nope'], Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Unknown parent' => ['user_admin', ['title' => 'Blues', 'parentId' => self::UNKNOWN], Response::HTTP_NOT_FOUND];
        yield 'Title taken' => ['user_admin', ['title' => 'Jazz'], Response::HTTP_CONFLICT];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCreations')]
    public function testARefusedCreation(?string $user, array $payload, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::CATEGORIES, $code, ['json' => $payload], $user);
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
    }

    // ---- Morceaux : lecture ----

    public static function provideSongLists(): Generator
    {
        yield 'Every song' => [[], 3];
        yield 'Directly in Rock' => [['category' => JukeboxTestDataSeeder::ROCK], 1];
        yield 'In the branch of Rock' => [['category' => JukeboxTestDataSeeder::ROCK, 'includeSubcategories' => 'true'], 3];
        yield 'Directly in Metal' => [['category' => JukeboxTestDataSeeder::METAL], 0];
        yield 'In the branch of Metal' => [['category' => JukeboxTestDataSeeder::METAL, 'includeSubcategories' => 'true'], 2];
        yield 'By title' => [['q' => 'KILLER'], 1];
        yield 'By title, in another category' => [['q' => 'killer', 'category' => JukeboxTestDataSeeder::ROCK], 0];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('provideSongLists')]
    public function testTheSongListFiltersOnACategoryOrItsBranch(array $query, int $count): void
    {
        $list = $this->ok(Request::METHOD_GET, self::SONGS, ['query' => $query]);

        self::assertCount($count, $list);
    }

    public static function provideSongOrders(): Generator
    {
        yield 'Newest first, by default' => [[], ['Breaking the Law', 'Painkiller', 'Highway Star']];
        yield 'By title' => [['order' => ['title' => 'asc']], ['Breaking the Law', 'Highway Star', 'Painkiller']];
        // Ex aequo (les deux morceaux de Heavy) : l'identifiant départage.
        yield 'By category title' => [['order' => ['category.title' => 'desc']], ['Highway Star', 'Painkiller', 'Breaking the Law']];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $titles
     */
    #[DataProvider('provideSongOrders')]
    public function testTheSongListSorts(array $query, array $titles): void
    {
        $list = $this->ok(Request::METHOD_GET, self::SONGS, ['query' => $query]);

        self::assertSame($titles, array_column($list, 'title'));
        self::assertArrayNotHasKey('updatedAt', $list[0]);
    }

    public function testASongShowsItsAuthorToTheAdministratorOnly(): void
    {
        $visitor = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG));
        $admin = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), [], 'user_admin');

        self::assertSame('Painkiller', $visitor['title']);
        self::assertSame('/uploads/audio/community/jukebox/' . JukeboxTestDataSeeder::HEAVY_SONG_FILE, $visitor['songUrl']);
        self::assertSame(['03:58', 238837, 3821446, 0], [$visitor['duration'], $visitor['msDuration'], $visitor['weight'], $visitor['nbListen']]);
        self::assertArrayNotHasKey('userAccountId', $visitor);
        self::assertSame($this->userIdOf(self::AUTHOR), $admin['userAccountId']);
    }

    public function testAnUnknownSongIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->song(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::SONGS . '?category=not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    // ---- Morceaux : écriture ----

    public function testAModeratorUploadsASongAndTheCategoryCountsIt(): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ]), 'user_moder_1', Response::HTTP_CREATED);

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
        $uploaded = $this->ok(Request::METHOD_POST, self::SONGS, $this->upload(['categoryId' => JukeboxTestDataSeeder::JAZZ] + $parameters, $this->mp3($tags)), self::AUTHOR, Response::HTTP_CREATED);

        self::assertSame($title, $uploaded['title']);
    }

    public static function provideRefusedUploads(): Generator
    {
        yield 'Without token' => [null, ['categoryId' => JukeboxTestDataSeeder::JAZZ], null, Response::HTTP_UNAUTHORIZED, null];
        yield 'As member' => ['user_member', ['categoryId' => JukeboxTestDataSeeder::JAZZ], null, Response::HTTP_FORBIDDEN, null];
        yield 'Not an MP3' => ['user_moder', ['categoryId' => JukeboxTestDataSeeder::JAZZ], 'not an mp3', Response::HTTP_UNPROCESSABLE_ENTITY, 'Please upload a valid audio file (MP3).'];
        yield 'Title too short' => ['user_moder', ['categoryId' => JukeboxTestDataSeeder::JAZZ, 'title' => 'A'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'The song title must be at least 2 characters long.'];
        yield 'Without category' => ['user_moder', [], null, Response::HTTP_UNPROCESSABLE_ENTITY, null];
        yield 'Unknown category' => ['user_moder', ['categoryId' => self::UNKNOWN], null, Response::HTTP_NOT_FOUND, null];
    }

    /**
     * @param array<string, string> $parameters
     */
    #[DataProvider('provideRefusedUploads')]
    public function testARefusedUpload(?string $user, array $parameters, ?string $contents, int $code, ?string $message): void
    {
        $this->fails(Request::METHOD_POST, self::SONGS, $code, $this->upload($parameters, $contents), $user, $message);
        self::assertSame(0, InMemorySongAudioStorage::count(), 'a refused upload leaves nothing in the bucket');
    }

    public function testTheAuthorReplacesTheFileKeepsTheTitleAndTheOldFileIsRemoved(): void
    {
        $first = $this->ok(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', $this->upload([], $this->mp3(['TIT2' => 'Get Wild'])), self::AUTHOR);
        $second = $this->ok(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', $this->upload(), 'user_admin');

        self::assertSame('Painkiller', $first['title'], 'the tags of a replacement file do not rename the song');
        self::assertSame(41700, $second['weight']);
        self::assertNotSame($first['songUrl'], $second['songUrl']);
        self::assertFalse(InMemorySongAudioStorage::has(basename($first['songUrl'])));
        self::assertTrue(InMemorySongAudioStorage::has(basename($second['songUrl'])));
    }

    public static function provideEditsByAnotherModerator(): Generator
    {
        yield 'Replace the file' => [Request::METHOD_POST, '/audio'];
        yield 'Rename' => [Request::METHOD_PATCH, ''];
        yield 'Delete' => [Request::METHOD_DELETE, ''];
    }

    #[DataProvider('provideEditsByAnotherModerator')]
    public function testAnotherModeratorCannotEditTheSong(string $method, string $suffix): void
    {
        $options = match ($method) {
            Request::METHOD_POST => $this->upload(),
            Request::METHOD_PATCH => ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['title' => 'Mine now']],
            default => [],
        };

        $this->fails($method, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . $suffix, Response::HTTP_FORBIDDEN, $options, 'user_moder_1', 'Only the administrator or the moderator who uploaded this song can change it.');
        self::assertSame(0, InMemorySongAudioStorage::count(), 'a refused replacement leaves nothing in the bucket');
    }

    public function testRenamingAndMovingASongMovesOneUnitBetweenTheCounters(): void
    {
        $patched = $this->patchSong(['title' => '  Painkiller (live)  ', 'categoryId' => JukeboxTestDataSeeder::JAZZ]);

        self::assertSame('Painkiller (live)', $patched['title']);
        self::assertSame(JukeboxTestDataSeeder::JAZZ, $patched['categoryId']);
        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY))['nbSong']);
        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::JAZZ))['nbSong']);
        self::assertSame(2, $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::ROCK))['nbSongTotal']);

        $renamed = $this->patchSong(['title' => 'Painkiller']);
        self::assertSame(JukeboxTestDataSeeder::JAZZ, $renamed['categoryId'], 'an absent field is left unchanged');
    }

    public static function provideRefusedPatches(): Generator
    {
        yield 'Title too short' => [['title' => 'A'], Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Category not a uuid' => [['categoryId' => 'nope'], Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'Unknown category' => [['categoryId' => self::UNKNOWN], Response::HTTP_NOT_FOUND];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedPatches')]
    public function testARefusedPatch(array $payload, int $code): void
    {
        $this->fails(Request::METHOD_PATCH, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), $code, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], self::AUTHOR);
    }

    public function testTheAuthorDeletesTheSongAndItsFile(): void
    {
        $replaced = $this->ok(Request::METHOD_POST, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/audio', $this->upload(), self::AUTHOR);

        $this->ok(Request::METHOD_DELETE, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), [], self::AUTHOR, Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemorySongAudioStorage::has(basename($replaced['songUrl'])));
        $this->fails(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), Response::HTTP_NOT_FOUND);
        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->category(JukeboxTestDataSeeder::HEAVY))['nbSong']);
    }

    public function testAVisitorCountsAListen(): void
    {
        $this->ok(Request::METHOD_PATCH, $this->song(JukeboxTestDataSeeder::HEAVY_SONG) . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH]], null, Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_PATCH, $this->song(self::UNKNOWN) . '/increment', Response::HTTP_NOT_FOUND, ['headers' => ['Content-Type' => self::MERGE_PATCH]]);

        self::assertSame(1, $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG))['nbListen']);
    }

    /**
     * Ce que fait le handler de `identity.user.deleted` : le morceau reste, sans auteur, et son
     * ancien auteur ne peut plus le retoucher.
     */
    public function testASongWhoseAuthorWasDeletedOnlyBelongsToTheAdministrator(): void
    {
        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $commandBus);
        $commandBus->dispatch(new ForgetJukeboxSongOwnerCommand($this->userIdOf(self::AUTHOR)));

        $admin = $this->ok(Request::METHOD_GET, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), [], 'user_admin');
        self::assertArrayNotHasKey('userAccountId', $admin);

        $this->fails(Request::METHOD_DELETE, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), Response::HTTP_FORBIDDEN, [], self::AUTHOR);
        $this->ok(Request::METHOD_DELETE, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), [], 'user_admin', Response::HTTP_NO_CONTENT);
    }

    // ---- Outils ----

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
            self::assertStringContainsString($message, $response->getContent(false));
        }
    }

    /**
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
    private function patchSong(array $payload): array
    {
        return $this->ok(Request::METHOD_PATCH, $this->song(JukeboxTestDataSeeder::HEAVY_SONG), [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], self::AUTHOR);
    }

    /**
     * @return array<string, mixed>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, mixed>
     */
    private function upload(array $parameters = [], ?string $contents = null): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => [
                'parameters' => $parameters,
                'files' => ['songFile' => new UploadedFile($this->tempFile($contents ?? $this->mp3()), 'Get Wild.mp3', 'audio/mpeg', null, true)],
            ],
        ];
    }

    /**
     * Un MP3 lisible par getID3 : 100 trames MPEG-1 Layer III silencieuses (≈ 2,6 s), précédées au
     * besoin d'un tag ID3v2.3 (trames texte, identifiant → valeur).
     *
     * @param array<string, string> $tags
     */
    private function mp3(array $tags = []): string
    {
        $tag = '';

        if ([] !== $tags) {
            $body = '';
            foreach ($tags as $id => $value) {
                $body .= $id . pack('N', strlen($value) + 1) . "\x00\x00\x00" . $value;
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
