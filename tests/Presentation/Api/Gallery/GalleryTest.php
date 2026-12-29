<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Gallery;

use App\Application\Gallery\Port\CategoryRepositoryInterface;
use App\Application\Gallery\Port\ImageRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemoryGalleryImageStorage;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrat de `/api/gallery` de l'API en_develop_v2, aux écarts près que décrivent
 * `GalleryCategoryResource` et `GalleryImageResource`.
 *
 * Lire est public ; toute écriture est réservée à l'administrateur (`user_admin`).
 */
final class GalleryTest extends BaseTest
{
    private const string CATEGORIES = self::URL_API . 'community/gallery/categories';

    private const string IMAGES = self::URL_API . 'community/gallery/images';

    private const string UNKNOWN = '1a2b3c4d-0099-4a00-8000-000000000099';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    /** PNG 1x1, valide pour `getimagesize()`. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/wcAAwAB/8z9R5UAAAAASUVORK5CYII=';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemoryGalleryImageStorage::reset();

        parent::setUp();
    }

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $categories = $container->get(CategoryRepositoryInterface::class);
        $images = $container->get(ImageRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$categories instanceof CategoryRepositoryInterface || !$images instanceof ImageRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Gallery test data services not found.');
        }

        new GalleryTestDataSeeder($categories, $images, $transactional)->seed();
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
        $art = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART));
        $oil = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));

        self::assertSame([0, 1, 3], [$art['level'], $art['nbImage'], $art['nbImageTotal']]);
        self::assertSame(['Painting'], array_column($art['children'], 'title'));
        self::assertTrue($art['hasChildren']);
        self::assertSame(1, $art['nbChildren']);
        self::assertSame([2, 2, 2], [$oil['level'], $oil['nbImage'], $oil['nbImageTotal']]);
        self::assertFalse($oil['hasChildren']);
        self::assertSame(0, $oil['nbChildren']);
        self::assertSame(['Art', 'Painting'], array_column($oil['ancestors'], 'title'));
        self::assertSame(GalleryTestDataSeeder::PAINTING, $oil['parentId']);
        self::assertArrayHasKey('updatedAt', $oil);
    }

    public static function provideCategoryLists(): Generator
    {
        $all = ['Art', 'Nature', 'Oil', 'Painting'];

        yield 'Every category, by title' => [[], $all];
        yield 'Roots' => [['level' => 0], ['Art', 'Nature']];
        yield 'Second level' => [['level' => '1'], ['Painting']];
        yield 'Deeper than the tree' => [['level' => 9], []];
        yield 'Children of Art' => [['parent' => GalleryTestDataSeeder::ART], ['Painting']];
        yield 'Children of Art, in upper case' => [['parent' => strtoupper(GalleryTestDataSeeder::ART)], ['Painting']];
        yield 'Children of a leaf' => [['parent' => GalleryTestDataSeeder::OIL], []];
        yield 'Children of an unknown category' => [['parent' => self::UNKNOWN], []];
        yield 'Level and parent' => [['level' => 1, 'parent' => GalleryTestDataSeeder::ART], ['Painting']];
        yield 'Level and parent that exclude each other' => [['level' => 0, 'parent' => GalleryTestDataSeeder::ART], []];

        // Un niveau illisible ne filtre pas.
        foreach (['-1', '', 'abc', '1.0', ['1']] as $unreadable) {
            yield sprintf('Unreadable level %s', json_encode($unreadable)) => [['level' => $unreadable], $all];
        }

        // Ex aequo (Painting et Oil, deux images chacune) : l'identifiant départage.
        yield 'By branch total' => [['order' => ['nbImageTotal' => 'desc']], ['Art', 'Painting', 'Oil', 'Nature']];
        yield 'By branch total, then by title' => [['order' => ['nbImageTotal' => 'asc', 'title' => 'asc']], ['Nature', 'Oil', 'Painting', 'Art']];
        yield 'By own images' => [['order' => ['nbImage' => 'desc']], ['Oil', 'Art', 'Painting', 'Nature']];
        yield 'Deepest first' => [['order' => ['level' => 'desc']], ['Oil', 'Painting', 'Art', 'Nature']];
        yield 'By level, then by branch total' => [['order' => ['level' => 'asc', 'nbImageTotal' => 'asc']], ['Nature', 'Art', 'Painting', 'Oil']];
        yield 'From the last title' => [['order' => ['title' => 'desc']], ['Painting', 'Oil', 'Nature', 'Art']];
        yield 'Unknown field' => [['order' => ['slug' => 'desc']], $all];
        yield 'Unknown direction' => [['order' => ['title' => 'sideways']], $all];
        yield 'Order without a field' => [['order' => 'title'], $all];

        yield 'By title' => [['q' => 'OIL'], ['Oil']];
        yield 'Search with spaces around and accents' => [['q' => ' PÀINT '], ['Painting']];
        yield 'Search and level' => [['q' => 'a', 'level' => 0], ['Art', 'Nature']];
        yield 'Search without any result' => [['q' => 'absent'], []];
        yield 'Search for a percent sign' => [['q' => '%'], []];
        yield 'Empty search' => [['q' => ''], $all];
        yield 'Search given as a list' => [['q' => ['oil']], $all];

        yield 'Paginated' => [['itemsPerPage' => 3, 'page' => 2], ['Painting'], 4, 2];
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
        [$art] = $this->ok(Request::METHOD_GET, self::CATEGORIES);

        self::assertSame(
            ['id', 'title', 'slug', 'level', 'nbImage', 'nbImageTotal', 'hasChildren', 'nbChildren', 'createdAt'],
            array_keys($art),
        );
        self::assertSame([GalleryTestDataSeeder::ART, 'art', 0, 1, 3, true, 1], [$art['id'], $art['slug'], $art['level'], $art['nbImage'], $art['nbImageTotal'], $art['hasChildren'], $art['nbChildren']]);
    }

    public function testTheCategoryListSortsByCreationDate(): void
    {
        $this->createCategory(['title' => 'Music']);

        self::assertSame('Music', $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['order' => ['createdAt' => 'desc']]])[0]['title']);
        self::assertSame('Art', $this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['order' => ['createdAt' => 'asc']]])[0]['title']);
    }

    public function testTheSearchReadsTheDescription(): void
    {
        $this->patchCategory(GalleryTestDataSeeder::NATURE, ['description' => 'Forêts et rivières']);

        self::assertSame(['Nature'], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => ['q' => 'riviere']]), 'title'));
    }

    /**
     * Ni la casse ni les accents ne changent la place d'un titre, dans la liste, sous sa catégorie
     * parente et dans le tri des images.
     */
    public function testATitleIsSortedWithoutItsCaseNorItsAccents(): void
    {
        $created = [];
        foreach (['Zoo' => GalleryTestDataSeeder::OIL_IMAGE, 'zebra' => GalleryTestDataSeeder::LAST_IMAGE, 'Éclair' => GalleryTestDataSeeder::ART_IMAGE] as $title => $item) {
            $created[$title] = $this->ok(Request::METHOD_POST, self::CATEGORIES, ['json' => ['title' => $title, 'parentId' => GalleryTestDataSeeder::NATURE]], 'user_admin', Response::HTTP_CREATED)['id'];
            $this->ok(Request::METHOD_PATCH, self::IMAGES . '/' . $item, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['categoryId' => $created[$title]]], 'user_admin');
        }
        $sorted = ['Éclair', 'zebra', 'Zoo'];
        $query = ['parent' => GalleryTestDataSeeder::NATURE];

        self::assertSame($sorted, array_column($this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query]), 'title'));
        self::assertSame(array_reverse($sorted), array_column($this->ok(Request::METHOD_GET, self::CATEGORIES, ['query' => $query + ['order' => ['title' => 'desc']]]), 'title'));
        self::assertSame($sorted, array_column($this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE))['children'], 'title'));
        self::assertSame(
            [GalleryTestDataSeeder::ART_IMAGE, GalleryTestDataSeeder::LAST_IMAGE, GalleryTestDataSeeder::OIL_IMAGE],
            array_column($this->ok(Request::METHOD_GET, self::IMAGES, ['query' => ['order' => ['category.title' => 'asc']]]), 'id'),
        );
    }

    public function testAnUnknownCategoryIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->category(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '/not-a-uuid', Response::HTTP_NOT_FOUND);
    }

    public function testAnIdentifierIsReadWhateverItsCase(): void
    {
        self::assertSame('Oil', $this->ok(Request::METHOD_GET, $this->category(strtoupper(GalleryTestDataSeeder::OIL)))['title']);
        self::assertSame(GalleryTestDataSeeder::OIL_IMAGE, $this->ok(Request::METHOD_GET, $this->image(strtoupper(GalleryTestDataSeeder::OIL_IMAGE)))['id']);
    }

    // ---- Catégories : écriture ----

    public function testAnAdministratorCreatesASubcategory(): void
    {
        $created = $this->ok(Request::METHOD_POST, self::CATEGORIES, [
            'json' => ['title' => 'Watercolour', 'description' => 'Paintings made with water.', 'parentId' => GalleryTestDataSeeder::PAINTING],
        ], 'user_admin', Response::HTTP_CREATED);

        self::assertSame('watercolour', $created['slug']);
        self::assertSame(2, $created['level']);
        self::assertSame(['Art', 'Painting'], array_column($created['ancestors'], 'title'));

        $painting = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::PAINTING));
        self::assertSame(['Oil', 'Watercolour'], array_column($painting['children'], 'title'));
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
        self::assertSame([0, 0, false, 0, []], [$created['nbImage'], $created['nbImageTotal'], $created['hasChildren'], $created['nbChildren'], $created['children']]);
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
        yield 'Parent in upper case' => [['title' => 'Music', 'parentId' => strtoupper(GalleryTestDataSeeder::ART)], ['parentId' => GalleryTestDataSeeder::ART, 'level' => 1]];
        yield 'Under the deepest one' => [['title' => 'Music', 'parentId' => GalleryTestDataSeeder::OIL], ['level' => 3]];
        yield 'What the service computes is not written' => [
            ['title' => 'Music', 'slug' => 'hack', 'level' => 7, 'nbImage' => 9],
            ['slug' => 'music', 'level' => 0],
        ];
    }

    public static function provideRefusedCreations(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $unreadable = Response::HTTP_BAD_REQUEST;
        $misformatted = 'The input data is misformatted.';
        $taken = 'A gallery category already has this title.';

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
        yield 'Parent is an address' => ['user_admin', ['title' => 'Music', 'parentId' => self::CATEGORIES . '/' . GalleryTestDataSeeder::ART], $invalid, 'parentId: This value is not a valid UUID.'];
        yield 'Unknown parent' => ['user_admin', ['title' => 'Music', 'parentId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The parent category does not exist.'];
        yield 'An identifier is not chosen' => ['user_admin', ['id' => self::UNKNOWN, 'title' => 'Music'], $unreadable, 'Update is not allowed for this operation.'];

        // Le titre donne le slug : deux titres de même slug se disputent la même adresse, où qu'ils soient dans l'arbre.
        yield 'Title taken' => ['user_admin', ['title' => 'Nature'], Response::HTTP_CONFLICT, $taken];
        yield 'Title taken, another case' => ['user_admin', ['title' => 'NATURE'], Response::HTTP_CONFLICT, $taken];
        yield 'Title taken, accents and punctuation aside' => ['user_admin', ['title' => 'Nâture !'], Response::HTTP_CONFLICT, $taken];
        yield 'Title taken in another branch' => ['user_admin', ['title' => 'Oil', 'parentId' => GalleryTestDataSeeder::NATURE], Response::HTTP_CONFLICT, $taken];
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
        yield 'Title taken' => [['title' => 'Nature'], 'Une catégorie de la galerie porte déjà ce titre.'];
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
        $before = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));

        $after = $this->patchCategory(GalleryTestDataSeeder::OIL, $payload);

        self::assertNotSame($before['updatedAt'], $after['updatedAt']);
        self::assertEquals($expected + $before, ['updatedAt' => $before['updatedAt']] + $after);
        self::assertSame($after, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL)));
    }

    public static function provideCorrections(): Generator
    {
        yield 'Title' => [['title' => 'Pastel'], ['title' => 'Pastel', 'slug' => 'pastel']];
        yield 'Case of the title' => [['title' => 'OIL'], ['title' => 'OIL']];
        yield 'Longest texts, with spaces around' => [
            ['title' => ' ' . str_repeat('b', 100) . ' ', 'description' => ' ' . str_repeat('é', 1000) . "\n"],
            ['title' => str_repeat('b', 100), 'slug' => str_repeat('b', 100), 'description' => str_repeat('é', 1000)],
        ];
        yield 'Description' => [['description' => ' Soft '], ['description' => 'Soft']];
        yield 'Everything' => [
            ['title' => 'Pastel', 'description' => 'Soft', 'parentId' => strtoupper(GalleryTestDataSeeder::NATURE)],
            [
                'title' => 'Pastel',
                'slug' => 'pastel',
                'description' => 'Soft',
                'parentId' => GalleryTestDataSeeder::NATURE,
                'level' => 1,
                'ancestors' => [['id' => GalleryTestDataSeeder::NATURE, 'title' => 'Nature', 'slug' => 'nature']],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideCorrectionsWithoutEffect')]
    public function testACorrectionThatChangesNothingKeepsTheDate(array $payload): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));

        self::assertSame($before, $this->patchCategory(GalleryTestDataSeeder::OIL, $payload));
    }

    public static function provideCorrectionsWithoutEffect(): Generator
    {
        yield 'Nothing' => [[]];
        yield 'Title null' => [['title' => null]];
        yield 'Same values' => [['title' => ' Oil ', 'description' => null, 'parentId' => strtoupper(GalleryTestDataSeeder::PAINTING)]];
        yield 'What the service computes' => [['slug' => 'x', 'level' => 0, 'nbImage' => 50, 'nbImageTotal' => 50]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedCorrections')]
    public function testARefusedCorrectionChangesNothing(array $payload, int $code, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, self::CATEGORIES);

        $this->fails(Request::METHOD_PATCH, $this->category(GalleryTestDataSeeder::PAINTING), $code, [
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
        yield 'Under itself' => [['parentId' => GalleryTestDataSeeder::PAINTING], $invalid, $cycle];
        yield 'Under itself, in upper case' => [['parentId' => strtoupper(GalleryTestDataSeeder::PAINTING)], $invalid, $cycle];
        yield 'Under its own child' => [['parentId' => GalleryTestDataSeeder::OIL], $invalid, $cycle];

        // Une seule erreur annule toute la correction.
        yield 'The title does not change without the parent' => [['title' => 'New', 'parentId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The parent category does not exist.'];
        yield 'The parent does not change without the title' => [['title' => 'nature', 'parentId' => null], Response::HTTP_CONFLICT, 'A gallery category already has this title.'];
    }

    public static function provideRefusedCategoryRequests(): Generator
    {
        $art = self::CATEGORIES . '/' . GalleryTestDataSeeder::ART;
        $unknown = self::CATEGORIES . '/' . self::UNKNOWN;
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['title' => 'Xx']];

        yield 'Patch without token' => [Request::METHOD_PATCH, $art, null, $patch, Response::HTTP_UNAUTHORIZED];
        yield 'Patch as member' => [Request::METHOD_PATCH, $art, 'user_member', $patch, Response::HTTP_FORBIDDEN];
        yield 'Patch as moderator' => [Request::METHOD_PATCH, $art, 'user_moder', $patch, Response::HTTP_FORBIDDEN];
        yield 'Patch unknown' => [Request::METHOD_PATCH, $unknown, 'user_admin', $patch, Response::HTTP_NOT_FOUND];
        yield 'Patch in plain JSON' => [Request::METHOD_PATCH, $art, 'user_admin', ['json' => ['title' => 'Xx']], Response::HTTP_UNSUPPORTED_MEDIA_TYPE];
        yield 'Put' => [Request::METHOD_PUT, $art, 'user_admin', ['json' => ['title' => 'Xx']], Response::HTTP_METHOD_NOT_ALLOWED];
        yield 'Delete without token' => [Request::METHOD_DELETE, $art, null, [], Response::HTTP_UNAUTHORIZED];
        yield 'Delete as member' => [Request::METHOD_DELETE, $art, 'user_member', [], Response::HTTP_FORBIDDEN];
        yield 'Delete unknown' => [Request::METHOD_DELETE, $unknown, 'user_admin', [], Response::HTTP_NOT_FOUND];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideRefusedCategoryRequests')]
    public function testARefusedCategoryRequest(string $method, string $url, ?string $user, array $options, int $code): void
    {
        $this->fails($method, $url, $code, $options, $user);

        self::assertSame('Art', $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART))['title']);
    }

    /**
     * Dans les fiches voisines aussi. Le cache n'est pas prouvé ici : en test, chaque requête repart à vide.
     */
    public function testARenamedCategoryIsRenamedEverywhereAndFreesItsTitle(): void
    {
        $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));
        $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART));

        $this->patchCategory(GalleryTestDataSeeder::PAINTING, ['title' => 'Canvas']);

        self::assertSame(['Art', 'Canvas'], array_column($this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL))['ancestors'], 'title'));
        self::assertSame(['canvas'], array_column($this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART))['children'], 'slug'));
        self::assertSame('Painting', $this->createCategory(['title' => 'Painting'])['title']);
    }

    public function testMovingABranchRecomputesItsPlace(): void
    {
        $moved = $this->patchCategory(GalleryTestDataSeeder::PAINTING, ['parentId' => GalleryTestDataSeeder::NATURE]);

        self::assertSame([1, 2], [$moved['level'], $moved['nbImageTotal']]);
        self::assertSame(['Nature'], array_column($moved['ancestors'], 'title'));

        $nature = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE));
        $art = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::ART));
        self::assertSame(2, $nature['nbImageTotal']);
        self::assertSame(1, $art['nbImageTotal']);

        $oil = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL));
        self::assertSame(['Nature', 'Painting'], array_column($oil['ancestors'], 'title'));
    }

    public function testANullParentMovesTheCategoryToTheRootAndANullDescriptionRemovesIt(): void
    {
        $this->patchCategory(GalleryTestDataSeeder::OIL, ['description' => 'Paintings made with oil.']);
        $patched = $this->patchCategory(GalleryTestDataSeeder::OIL, ['title' => 'Oil painting']);

        self::assertSame('Paintings made with oil.', $patched['description'], 'an absent field is left unchanged');
        self::assertSame(GalleryTestDataSeeder::PAINTING, $patched['parentId']);

        $patched = $this->patchCategory(GalleryTestDataSeeder::OIL, ['parentId' => null, 'description' => null]);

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
            $this->fails(Request::METHOD_PATCH, $this->category(GalleryTestDataSeeder::NATURE), Response::HTTP_UNPROCESSABLE_ENTITY, [
                'headers' => ['Content-Type' => self::MERGE_PATCH],
                'json' => ['parentId' => $parentId],
            ], 'user_admin', 'parentId: ' . $message);
        }
    }

    public function testACategoryCannotMoveUnderItsOwnBranch(): void
    {
        $this->fails(Request::METHOD_PATCH, $this->category(GalleryTestDataSeeder::ART), Response::HTTP_UNPROCESSABLE_ENTITY, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['parentId' => GalleryTestDataSeeder::OIL],
        ], 'user_admin', 'A category cannot be moved under itself or one of its subcategories.');
    }

    public function testOnlyAnEmptyCategoryIsDeleted(): void
    {
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::PAINTING), Response::HTTP_CONFLICT, [], 'user_admin', 'A category with subcategories cannot be deleted.');
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::OIL), Response::HTTP_CONFLICT, [], 'user_admin', 'A category with images cannot be deleted.');
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::NATURE), Response::HTTP_FORBIDDEN, [], 'user_moder');

        $this->ok(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::NATURE), [], 'user_admin', Response::HTTP_NO_CONTENT);
        $this->fails(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::NATURE), Response::HTTP_NOT_FOUND, [], 'user_admin');
        self::assertSame(['Art', 'Oil', 'Painting'], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'title'));
    }

    /**
     * Le chemin que propose le refus : déplacer ce que la catégorie contient, puis la supprimer.
     */
    public function testAnEmptiedCategoryIsDeletedWithoutLosingItsFormerContent(): void
    {
        $this->moveImage(GalleryTestDataSeeder::ART_IMAGE, GalleryTestDataSeeder::NATURE);
        $this->patchCategory(GalleryTestDataSeeder::PAINTING, ['parentId' => null]);

        $this->ok(Request::METHOD_DELETE, $this->category(GalleryTestDataSeeder::ART), [], 'user_admin', Response::HTTP_NO_CONTENT);

        self::assertSame(['Nature' => 1, 'Oil' => 2, 'Painting' => 2], array_column($this->ok(Request::METHOD_GET, self::CATEGORIES), 'nbImageTotal', 'title'));
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::IMAGES));
    }

    // ---- Images : lecture ----

    public static function provideImageLists(): Generator
    {
        [$art, $oil, $last] = [GalleryTestDataSeeder::ART_IMAGE, GalleryTestDataSeeder::OIL_IMAGE, GalleryTestDataSeeder::LAST_IMAGE];
        $all = [$last, $oil, $art];
        $inArt = ['category' => GalleryTestDataSeeder::ART];

        yield 'Every image, newest first' => [[], $all];
        yield 'Directly in Art' => [$inArt, [$art]];
        yield 'In the branch of Art' => [$inArt + ['includeSubcategories' => 'true'], $all];
        yield 'In the branch of Art, written 1' => [$inArt + ['includeSubcategories' => '1'], $all];
        yield 'Without the branch of Art' => [$inArt + ['includeSubcategories' => 'false'], [$art]];
        yield 'Unreadable branch' => [$inArt + ['includeSubcategories' => 'maybe'], [$art]];
        yield 'Directly in Painting' => [['category' => GalleryTestDataSeeder::PAINTING], []];
        yield 'In the branch of Painting' => [['category' => GalleryTestDataSeeder::PAINTING, 'includeSubcategories' => 'true'], [$last, $oil]];
        yield 'In a leaf and its empty branch' => [['category' => GalleryTestDataSeeder::OIL, 'includeSubcategories' => 'true'], [$last, $oil]];
        yield 'Category in upper case' => [['category' => strtoupper(GalleryTestDataSeeder::ART), 'includeSubcategories' => 'true'], $all];
        yield 'Unknown category' => [['category' => self::UNKNOWN], []];
        yield 'Branch of an unknown category' => [['category' => self::UNKNOWN, 'includeSubcategories' => 'true'], []];
        yield 'A branch without a category' => [['includeSubcategories' => 'true'], $all];
        yield 'Empty category' => [['category' => ''], $all];

        yield 'Oldest first' => [['order' => ['createdAt' => 'asc']], [$art, $oil, $last]];
        yield 'By file name' => [['order' => ['imageName' => 'asc']], [$oil, $last, $art]];
        yield 'By category, then newest first' => [['order' => ['category.title' => 'asc', 'createdAt' => 'desc']], [$art, $last, $oil]];
        yield 'Sorted within a branch' => [['category' => GalleryTestDataSeeder::PAINTING, 'includeSubcategories' => 'true', 'order' => ['createdAt' => 'asc']], [$oil, $last]];
        yield 'Unknown field' => [['order' => ['weight' => 'asc']], $all];
        yield 'Unknown direction' => [['order' => ['createdAt' => 'sideways']], $all];

        yield 'Second page' => [['page' => 2, 'itemsPerPage' => 2], [$art], 3, 2];
        yield 'Second page of a branch' => [['category' => GalleryTestDataSeeder::PAINTING, 'includeSubcategories' => 'true', 'page' => 2, 'itemsPerPage' => 1], [$oil], 2, 2];
        yield 'Beyond the last page' => [['page' => 99], [], 3, 1];
        yield 'More than the maximum per page' => [['itemsPerPage' => 1000], $all];
        yield 'Unreadable page and size' => [['page' => 'abc', 'itemsPerPage' => '-1'], $all];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expected
     */
    #[DataProvider('provideImageLists')]
    public function testTheImageListFiltersOnACategoryOrItsBranch(array $query, array $expected, ?int $total = null, ?int $pages = null): void
    {
        self::assertSame($expected, array_column($this->page(self::IMAGES, $query, $total ?? count($expected), $pages), 'id'));
    }

    public function testTheImageListSortsByViews(): void
    {
        $this->countView(GalleryTestDataSeeder::OIL_IMAGE);

        $images = $this->ok(Request::METHOD_GET, self::IMAGES, ['query' => ['order' => ['nbView' => 'desc', 'createdAt' => 'asc']]]);

        self::assertSame([GalleryTestDataSeeder::OIL_IMAGE, GalleryTestDataSeeder::ART_IMAGE, GalleryTestDataSeeder::LAST_IMAGE], array_column($images, 'id'));
        self::assertSame([1, 0, 0], array_column($images, 'nbView'));
    }

    public function testTheImageListSortsByCategoryTitle(): void
    {
        $list = $this->ok(Request::METHOD_GET, self::IMAGES, ['query' => ['order' => ['category.title' => 'asc']]]);

        self::assertSame([GalleryTestDataSeeder::ART, GalleryTestDataSeeder::OIL, GalleryTestDataSeeder::OIL], array_column($list, 'categoryId'));
        self::assertSame(204800, $list[0]['weight'], 'a gallery card shows the file size');
    }

    public function testAVisitorReadsAnImage(): void
    {
        $image = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        self::assertSame('/uploads/images/community/gallery/' . GalleryTestDataSeeder::OIL_IMAGE_NAME, $image['imageUrl']);
        self::assertSame([1280, 960, 204800, 0], [$image['width'], $image['height'], $image['weight'], $image['nbView']]);
    }

    public function testAnUnknownImageIsNotFound(): void
    {
        $this->fails(Request::METHOD_GET, $this->image(self::UNKNOWN), Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::IMAGES . '?category=not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'category: This value is not a valid UUID.');
        $this->fails(Request::METHOD_GET, self::CATEGORIES . '?parent=not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY, [], null, 'parent: This value is not a valid UUID.');
        self::assertCount(4, $this->ok(Request::METHOD_GET, self::CATEGORIES . '?parent='));
    }

    // ---- Images : écriture ----

    public function testTheAdministratorUploadsAnImageAndTheCategoryCountsIt(): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::IMAGES, $this->upload(GalleryTestDataSeeder::NATURE), 'user_admin', Response::HTTP_CREATED);

        self::assertSame(GalleryTestDataSeeder::NATURE, $uploaded['categoryId']);
        self::assertSame([1, 1, 0], [$uploaded['width'], $uploaded['height'], $uploaded['nbView']]);
        self::assertMatchesRegularExpression('#^/uploads/images/community/gallery/[a-z0-9]{32}\.png$#', $uploaded['imageUrl']);
        self::assertTrue(InMemoryGalleryImageStorage::has(basename($uploaded['imageUrl'])));

        $nature = $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE));
        self::assertSame([1, 1], [$nature['nbImage'], $nature['nbImageTotal']]);
    }

    public static function provideRefusedUploads(): Generator
    {
        $nature = GalleryTestDataSeeder::NATURE;
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'Without token' => [null, $nature, Response::HTTP_UNAUTHORIZED];
        yield 'As member' => ['user_member', $nature, Response::HTTP_FORBIDDEN];
        yield 'As moderator' => ['user_moder', $nature, Response::HTTP_FORBIDDEN];
        yield 'Without category' => ['user_admin', null, $invalid, 'categoryId: Please choose a category.'];
        yield 'Empty category' => ['user_admin', '', $invalid, 'categoryId: Please choose a category.'];
        yield 'Category not a uuid' => ['user_admin', 'nope', $invalid, 'categoryId: This value is not a valid UUID.'];
        yield 'Several categories' => ['user_admin', [$nature], Response::HTTP_BAD_REQUEST, 'The input data is misformatted.'];
        yield 'Unknown category' => ['user_admin', self::UNKNOWN, Response::HTTP_NOT_FOUND, 'The category does not exist.'];
    }

    /**
     * @param string|list<string>|null $categoryId
     */
    #[DataProvider('provideRefusedUploads')]
    public function testARefusedUpload(?string $user, string|array|null $categoryId, int $code, ?string $message = null): void
    {
        $this->fails(Request::METHOD_POST, self::IMAGES, $code, $this->upload($categoryId), $user, $message);

        self::assertSame(0, InMemoryGalleryImageStorage::count(), 'a refused upload leaves nothing in the bucket');
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::IMAGES));
        self::assertSame(0, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::NATURE))['nbImage']);
    }

    public static function provideRefusedFiles(): Generator
    {
        yield 'Not an image' => ['not an image', 'Please upload a valid image (PNG or JPEG)'];
        yield 'Gif' => [base64_decode('R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==', true), 'image/gif'];
        // Un SVG peut porter un script, exécuté dans le navigateur de qui l'ouvre.
        yield 'Svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'];
        yield 'Empty file' => ['', 'Please upload an image.'];
        yield 'Cut after its first bytes' => [substr(self::png(), 0, 20), 'The image cannot be read.'];
        yield 'Without dimensions' => [self::png(0, 0), 'The image cannot be read.'];
        yield 'Too heavy' => [str_pad(self::png(), 5242881, "\0"), 'The image must be at most 5242880 bytes.'];
        yield 'Too wide' => [self::png(2561, 1920), 'The image must be at most 2560x1920 pixels.'];
        yield 'Too high' => [self::png(2560, 1921), 'The image must be at most 2560x1920 pixels.'];
    }

    /**
     * Le même fichier est refusé au dépôt et au remplacement, où l'image garde le sien.
     */
    #[DataProvider('provideRefusedFiles')]
    public function testARefusedFileIsNeverStored(string $contents, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        $this->fails(Request::METHOD_POST, self::IMAGES, Response::HTTP_UNPROCESSABLE_ENTITY, $this->upload(GalleryTestDataSeeder::NATURE, $contents), 'user_admin', $message);
        $this->fails(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, $this->upload(null, $contents), 'user_admin', $message);

        self::assertSame(0, InMemoryGalleryImageStorage::count());
        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE)));
        self::assertCount(3, $this->ok(Request::METHOD_GET, self::IMAGES));
    }

    public function testAnUploadWithoutAFileReportsEveryMistakeAtOnce(): void
    {
        $multipart = ['headers' => ['Content-Type' => 'multipart/form-data']];

        $this->fails(Request::METHOD_POST, self::IMAGES, Response::HTTP_UNPROCESSABLE_ENTITY, $multipart, 'user_admin', "imageFile: Please upload an image.\ncategoryId: Please choose a category.");
        $this->fails(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, $multipart, 'user_admin', 'imageFile: Please upload an image.');
        $this->fails(Request::METHOD_POST, self::IMAGES, Response::HTTP_BAD_REQUEST, $multipart + ['extra' => ['parameters' => ['categoryId' => GalleryTestDataSeeder::NATURE, 'imageFile' => 'gallery.png']]], 'user_admin', 'The input data is misformatted.');
        $this->fails(Request::METHOD_POST, self::IMAGES, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['json' => ['categoryId' => GalleryTestDataSeeder::NATURE]], 'user_admin');
    }

    /**
     * Le nom et le type annoncés par le client ne comptent pas : le contenu décide de l'extension.
     */
    public function testAnUploadTrustsTheContentAndNotTheClient(): void
    {
        $uploaded = $this->ok(Request::METHOD_POST, self::IMAGES, $this->upload(GalleryTestDataSeeder::NATURE, self::png(), 'shell.php', 'image/jpeg'), 'user_admin', Response::HTTP_CREATED);

        self::assertMatchesRegularExpression('#/[a-z0-9]{32}\.png$#', $uploaded['imageUrl']);
    }

    /**
     * Les mesures sont lues dans le fichier : ce que le client écrit à côté est ignoré.
     */
    public function testAnUploadAcceptsTheLargestImageAndMeasuresItItself(): void
    {
        $options = $this->upload(strtoupper(GalleryTestDataSeeder::NATURE), str_pad(self::png(2560, 1920), 5242880, "\0"));
        $options['extra']['parameters'] += ['width' => '1', 'nbView' => '99', 'foo' => ['a' => 'x']];

        $uploaded = $this->ok(Request::METHOD_POST, self::IMAGES, $options, 'user_admin', Response::HTTP_CREATED);

        self::assertSame([GalleryTestDataSeeder::NATURE, 2560, 1920, 5242880, 0], [$uploaded['categoryId'], $uploaded['width'], $uploaded['height'], $uploaded['weight'], $uploaded['nbView']]);
        self::assertSame($uploaded, $this->ok(Request::METHOD_GET, $this->image($uploaded['id'])));
        self::assertSame($uploaded['id'], $this->ok(Request::METHOD_GET, self::IMAGES)[0]['id'], 'the newest comes first');
    }

    public function testAReplacedFileKeepsTheRestOfTheImage(): void
    {
        $this->countView(GalleryTestDataSeeder::OIL_IMAGE);
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        // Une catégorie jointe au fichier ne déplace pas l'image : c'est l'affaire du PATCH.
        $after = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(GalleryTestDataSeeder::NATURE, self::png(30, 20)), 'user_admin');

        self::assertSame([30, 20, 68], [$after['width'], $after['height'], $after['weight']]);
        foreach (['id', 'categoryId', 'nbView', 'createdAt'] as $kept) {
            self::assertSame($before[$kept], $after[$kept]);
        }
        self::assertNotSame($before['updatedAt'], $after['updatedAt']);
        self::assertSame($after, $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE)));
        self::assertSame(2, $this->ok(Request::METHOD_GET, $this->category(GalleryTestDataSeeder::OIL))['nbImage']);
    }

    public function testReplacingTheFileOfAnUnknownImageStoresNothing(): void
    {
        $this->fails(Request::METHOD_POST, $this->image(self::UNKNOWN) . '/image', Response::HTTP_NOT_FOUND, $this->upload(), 'user_admin', 'Gallery image not found.');

        self::assertSame(0, InMemoryGalleryImageStorage::count());
    }

    public function testTheAdministratorReplacesTheFileAndTheOldOneIsRemoved(): void
    {
        $first = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(), 'user_admin');
        $second = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(), 'user_admin');

        self::assertNotSame($first['imageUrl'], $second['imageUrl']);
        self::assertFalse(InMemoryGalleryImageStorage::has(basename($first['imageUrl'])));
        self::assertTrue(InMemoryGalleryImageStorage::has(basename($second['imageUrl'])));
    }

    public static function provideAdministratorEdits(): Generator
    {
        yield 'Replace the file' => [Request::METHOD_POST, '/image'];
        yield 'Move' => [Request::METHOD_PATCH, ''];
        yield 'Delete' => [Request::METHOD_DELETE, ''];
    }

    #[DataProvider('provideAdministratorEdits')]
    public function testOnlyTheAdministratorEditsAnImage(string $method, string $suffix): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        foreach (['user_moder' => Response::HTTP_FORBIDDEN, 'user_member' => Response::HTTP_FORBIDDEN, '' => Response::HTTP_UNAUTHORIZED] as $user => $code) {
            $options = match ($method) {
                Request::METHOD_POST => $this->upload(),
                Request::METHOD_PATCH => ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['categoryId' => GalleryTestDataSeeder::NATURE]],
                default => [],
            };

            $this->fails($method, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . $suffix, $code, $options, '' === $user ? null : $user);
        }

        self::assertSame(0, InMemoryGalleryImageStorage::count(), 'a refused replacement leaves nothing in the bucket');
        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE)));
    }

    public function testMovingAnImageMovesOneUnitBetweenTheCounters(): void
    {
        $moved = $this->moveImage(GalleryTestDataSeeder::OIL_IMAGE, strtoupper(GalleryTestDataSeeder::NATURE));

        self::assertSame(GalleryTestDataSeeder::NATURE, $moved['categoryId']);
        self::assertSame([[1, 2], [1, 1], [1, 1], [0, 1]], $this->counters());
        self::assertSame([GalleryTestDataSeeder::OIL_IMAGE], array_column($this->ok(Request::METHOD_GET, self::IMAGES, ['query' => ['category' => GalleryTestDataSeeder::NATURE]]), 'id'));
    }

    public function testMovingAnImageWhereItAlreadyIsChangesNothing(): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        self::assertSame($before, $this->moveImage(GalleryTestDataSeeder::OIL_IMAGE, GalleryTestDataSeeder::OIL));
        self::assertSame([[1, 3], [0, 0], [2, 2], [0, 2]], $this->counters());
    }

    public static function provideRefusedMoves(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'Nothing' => [[], $invalid, 'categoryId: Please choose a category.'];
        yield 'Null' => [['categoryId' => null], $invalid, 'categoryId: Please choose a category.'];
        yield 'Empty' => [['categoryId' => ''], $invalid, 'categoryId: Please choose a category.'];
        yield 'Not a uuid' => [['categoryId' => 'nope'], $invalid, 'categoryId: This value is not a valid UUID.'];
        yield 'A number' => [['categoryId' => 4], Response::HTTP_BAD_REQUEST, 'The input data is misformatted.'];
        yield 'Unknown' => [['categoryId' => self::UNKNOWN], Response::HTTP_NOT_FOUND, 'The category does not exist.'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedMoves')]
    public function testARefusedMoveLeavesTheImageAndTheCounters(array $payload, int $code, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        $this->fails(Request::METHOD_PATCH, $this->image(GalleryTestDataSeeder::OIL_IMAGE), $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], 'user_admin', $message);

        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE)));
        self::assertSame([[1, 3], [0, 0], [2, 2], [0, 2]], $this->counters());
    }

    public function testAMoveWritesNothingButTheCategory(): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        $after = $this->moveImage(GalleryTestDataSeeder::OIL_IMAGE, GalleryTestDataSeeder::NATURE, ['nbView' => 99, 'weight' => 1, 'imageUrl' => 'https://example.com/x.png']);

        self::assertNotSame($before['updatedAt'], $after['updatedAt']);
        self::assertSame(['categoryId' => GalleryTestDataSeeder::NATURE, 'updatedAt' => $after['updatedAt']], array_diff_assoc($after, $before));
    }

    public function testTheAdministratorDeletesTheImageAndItsFile(): void
    {
        $replaced = $this->ok(Request::METHOD_POST, $this->image(GalleryTestDataSeeder::OIL_IMAGE) . '/image', $this->upload(), 'user_admin');

        $this->ok(Request::METHOD_DELETE, $this->image(GalleryTestDataSeeder::OIL_IMAGE), [], 'user_admin', Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemoryGalleryImageStorage::has(basename($replaced['imageUrl'])));
        $this->fails(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE), Response::HTTP_NOT_FOUND);
        self::assertSame([[1, 2], [0, 0], [1, 1], [0, 1]], $this->counters());
        $this->fails(Request::METHOD_DELETE, $this->image(GalleryTestDataSeeder::OIL_IMAGE), Response::HTTP_NOT_FOUND, [], 'user_admin', 'Gallery image not found.');
    }

    /**
     * Chaque appel compte une vue et une seule, quoi que dise le corps, et ne passe pas pour une
     * correction de l'image.
     */
    public function testAVisitorCountsAView(): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE));

        $this->countView(GalleryTestDataSeeder::OIL_IMAGE);
        $this->countView(strtoupper(GalleryTestDataSeeder::OIL_IMAGE), '{"nbView":500}');
        $this->countView(GalleryTestDataSeeder::OIL_IMAGE, '{');

        self::assertSame(['nbView' => 3] + $before, ['nbView' => 3] + $this->ok(Request::METHOD_GET, $this->image(GalleryTestDataSeeder::OIL_IMAGE)));
        self::assertSame([0, 3, 0], array_column($this->ok(Request::METHOD_GET, self::IMAGES), 'nbView'), 'the other images are not counted');
    }

    public static function provideRefusedViews(): Generator
    {
        $image = self::IMAGES . '/' . GalleryTestDataSeeder::OIL_IMAGE . '/increment';

        yield 'Unknown image' => [Request::METHOD_PATCH, self::IMAGES . '/' . self::UNKNOWN . '/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Identifier of a category' => [Request::METHOD_PATCH, self::IMAGES . '/' . GalleryTestDataSeeder::OIL . '/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Not an identifier' => [Request::METHOD_PATCH, self::IMAGES . '/oil/increment', [], Response::HTTP_NOT_FOUND];
        yield 'Invalid token' => [Request::METHOD_PATCH, $image, ['auth_bearer' => 'x.y.z'], Response::HTTP_UNAUTHORIZED];
        yield 'By a link' => [Request::METHOD_GET, $image, [], Response::HTTP_METHOD_NOT_ALLOWED];
        yield 'By POST' => [Request::METHOD_POST, $image, ['json' => []], Response::HTTP_METHOD_NOT_ALLOWED];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideRefusedViews')]
    public function testARefusedViewCountsNothing(string $method, string $url, array $options, int $code): void
    {
        $this->fails($method, $url, $code, $options + ['headers' => ['Content-Type' => self::MERGE_PATCH]]);

        self::assertSame([0, 0, 0], array_column($this->ok(Request::METHOD_GET, self::IMAGES), 'nbView'));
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
     * @return list<array{mixed, mixed}> images directes et de la branche, d'Art, Nature, Oil et Painting
     */
    private function counters(): array
    {
        return array_map(
            static fn (array $category): array => [$category['nbImage'], $category['nbImageTotal']],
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

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function moveImage(string $id, string $categoryId, array $extra = []): array
    {
        return $this->ok(Request::METHOD_PATCH, $this->image($id), [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['categoryId' => $categoryId] + $extra,
        ], 'user_admin');
    }

    private function countView(string $id, string $body = '{}'): void
    {
        $this->ok(Request::METHOD_PATCH, $this->image($id) . '/increment', ['headers' => ['Content-Type' => self::MERGE_PATCH], 'body' => $body], null, Response::HTTP_NO_CONTENT);
    }

    /**
     * L'image de test, dont l'en-tête annonce ces dimensions : `getimagesize()` ne lit que lui.
     */
    private static function png(int $width = 1, int $height = 1): string
    {
        return substr_replace(base64_decode(self::PNG, true), pack('NN', $width, $height), 16, 8);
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
     * @return array<string, mixed>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    /**
     * @param string|list<string>|null $categoryId
     *
     * @return array<string, mixed>
     */
    private function upload(string|array|null $categoryId = null, ?string $contents = null, string $name = 'gallery.png', string $mimeType = 'image/png'): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => [
                'parameters' => null === $categoryId ? [] : ['categoryId' => $categoryId],
                'files' => ['imageFile' => new UploadedFile($this->tempFile($contents ?? self::png()), $name, $mimeType, null, true)],
            ],
        ];
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gallery-api-');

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

    private function image(string $id): string
    {
        return self::IMAGES . '/' . $id;
    }
}
