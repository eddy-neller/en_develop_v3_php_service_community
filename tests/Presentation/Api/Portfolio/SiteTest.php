<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Portfolio;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemorySiteImageStorage;
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use DateTimeInterface;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

/**
 * Contrat de `/api/sites` de l'API en_develop_v2, aux écarts près que décrit `SiteResource`.
 */
final class SiteTest extends BaseTest
{
    protected const string URL_API_OPE = self::URL_API . 'community/sites';

    private const string ITEM = self::URL_API_OPE . '/' . SiteTestDataSeeder::ANCHOR_ID;

    private const string UNPUBLISHED_ITEM = self::URL_API_OPE . '/' . SiteTestDataSeeder::UNPUBLISHED_ID;

    private const string UNKNOWN_ITEM = self::URL_API_OPE . '/550e8400-e29b-41d4-a716-446655440099';

    private const string INVALID_ITEM = self::URL_API_OPE . '/invalid-uuid';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array COLLECTION_SERIALIZATION = [
        // `imageUrl` est omis quand il est nul (`skip_null_values` d'API Platform).
        'hasKey' => ['id', 'title', 'slug', 'date', 'nbClic', 'createdAt'],
        'hasNotKey' => ['url', 'role', 'description', 'technologie', 'published', 'translations', 'updatedAt'],
    ];

    private const array ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'slug', 'url', 'date', 'role', 'technologie', 'description', 'nbClic', 'imageUrl', 'createdAt', 'updatedAt'],
        'hasNotKey' => ['published', 'translations'],
    ];

    private const array ADMIN_ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'published', 'translations', 'role', 'description'],
    ];

    /** PNG 1x1, valide pour `getimagesize()`. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/wcAAwAB/8z9R5UAAAAASUVORK5CYII=';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemorySiteImageStorage::reset();

        parent::setUp();
    }

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $sites = $container->get(SiteRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$sites instanceof SiteRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Portfolio test data services not found.');
        }

        new SiteTestDataSeeder($sites, $transactional)->seed();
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

    public function testColSite(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, [], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION,
        ]);
    }

    /**
     * @param list<int> $expected numéros des sites attendus, dans l'ordre
     */
    #[DataProvider('provideLists')]
    public function testColSiteReturnsExactlyTheRequestedPage(?string $user, array $query, array $expected, int $total, int $pages): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => $query] + $this->as($user));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        self::assertSame(
            array_map(static fn (int $index): string => 'Site ' . $index, $expected),
            array_column($response->toArray(), 'title'),
        );
        self::assertSame((string) $total, $response->getHeaders()['x-total-count'][0]);
        self::assertSame((string) $pages, $response->getHeaders()['x-total-pages'][0]);
    }

    public static function provideLists(): Generator
    {
        $visible = [3, 2, 1];
        $all = [5, 4, 3, 2, 1];

        yield 'Last page of a visitor' => [null, ['page' => 2, 'itemsPerPage' => 2], [1], 3, 2];
        yield 'Middle page of an admin' => ['user_admin', ['page' => 2, 'itemsPerPage' => 2], [3, 2], 5, 3];
        yield 'Page after the last one' => [null, ['page' => 99], [], 3, 1];

        yield 'Moderator sees what a visitor sees' => ['user_moder', [], $visible, 3, 1];
        yield 'Moderator cannot ask for unpublished sites' => ['user_moder', ['published' => 'false'], $visible, 3, 1];
        yield 'Admin asks for published sites' => ['user_admin', ['published' => 'true'], $visible, 3, 1];
        yield 'Admin sends an unreadable publication' => ['user_admin', ['published' => 'maybe'], $all, 5, 1];
        yield 'Admin sends an empty publication' => ['user_admin', ['published' => ''], $all, 5, 1];
        yield 'Admin sorts by publication, then by title' => [
            'user_admin', ['order' => ['published' => 'asc', 'title' => 'asc']], [4, 5, 1, 2, 3], 5, 1,
        ];

        // Un tri illisible est ignoré, jamais refusé : l'ordre par défaut répond.
        yield 'Field that cannot be sorted' => [null, ['order' => ['url' => 'asc']], $visible, 3, 1];
        yield 'Unknown sort direction' => [null, ['order' => ['title' => 'sideways']], $visible, 3, 1];

        yield 'Search in the url' => [null, ['q' => 'site-2.example'], [2], 1, 1];
        yield 'Search in the description' => [null, ['q' => 'DESCRIPTION 1'], [1], 1, 1];
        yield 'Search in the technology' => [null, ['q' => 'sql'], $visible, 3, 1];
        yield 'Search in the English role' => [null, ['q' => 'developer 3'], [3], 1, 1];
        yield 'Search among unpublished sites' => ['user_admin', ['q' => 'site', 'published' => 'false'], [5, 4], 2, 1];
        yield 'Search without any result' => [null, ['q' => 'absent'], [], 0, 0];
        yield 'Search for a percent sign' => [null, ['q' => '%'], [], 0, 0];
    }

    /**
     * Les sites de test se rangent de la même façon par date, titre ou création : l'ancre est
     * déplacée pour que chaque tri donne un ordre qui lui est propre.
     *
     * @param array<string, string> $order
     * @param list<string>          $expected
     */
    #[DataProvider('provideSorts')]
    public function testColSiteSortsOnTheRequestedField(array $order, array $expected): void
    {
        $this->patch(['title' => 'A moved site', 'date' => '2012-01-01']);

        $sites = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => $order]]);

        self::assertSame($expected, array_column($sites, 'title'));
    }

    public static function provideSorts(): Generator
    {
        yield 'Title' => [['title' => 'asc'], ['A moved site', 'Site 1', 'Site 2']];
        yield 'Date' => [['date' => 'asc'], ['Site 1', 'A moved site', 'Site 2']];
        yield 'Date by default, newest first' => [[], ['Site 2', 'A moved site', 'Site 1']];
        yield 'Creation' => [['createdAt' => 'asc'], ['Site 1', 'Site 2', 'A moved site']];
        yield 'Clicks' => [['nbClic' => 'desc'], ['A moved site', 'Site 2', 'Site 1']];
    }

    public function testColSiteSortsATitleWithoutItsAccents(): void
    {
        $this->patch(['title' => 'Éclair']);

        $sites = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => ['title' => 'asc']]]);

        self::assertSame(['Éclair', 'Site 1', 'Site 2'], array_column($sites, 'title'));
    }

    public function testColSiteShowsVisitorsOnlyPublishedSitesNewestFirst(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'query' => ['published' => 'false'],
        ]);
        self::assertNotNull($response);

        $items = $response->toArray();

        self::assertCount(SiteTestDataSeeder::PUBLISHED_COUNT, $items);
        self::assertSame(SiteTestDataSeeder::ANCHOR_TITLE, $items[0]['title']);
        self::assertSame('/uploads/images/community/site/' . SiteTestDataSeeder::ANCHOR_IMAGE, $items[0]['imageUrl']);
        self::assertSame((string) SiteTestDataSeeder::PUBLISHED_COUNT, $response->getHeaders()['x-total-count'][0]);
    }

    public function testColSiteLetsAnAdminFilterOnPublication(): void
    {
        $all = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['auth_bearer' => $this->getToken($this->userAdmin)]);
        $unpublished = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'auth_bearer' => $this->getToken($this->userAdmin),
            'query' => ['published' => 'false'],
        ]);
        self::assertNotNull($all);
        self::assertNotNull($unpublished);

        self::assertSame((string) SiteTestDataSeeder::COUNT, $all->getHeaders()['x-total-count'][0]);
        self::assertSame(
            ['Site 5', 'Site 4'],
            array_column($unpublished->toArray(), 'title'),
        );
        self::assertFalse($unpublished->toArray()[0]['published']);
    }

    public function testColSiteSearchesItsTextsAmongTheVisibleSites(): void
    {
        $visitor = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => 'SITE 4']]);
        $admin = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'auth_bearer' => $this->getToken($this->userAdmin),
            'query' => ['q' => 'SITE 4'],
        ]);
        self::assertNotNull($visitor);
        self::assertNotNull($admin);

        self::assertSame([], $visitor->toArray());
        self::assertSame(['Site 4'], array_column($admin->toArray(), 'title'));
        self::assertSame('1', $admin->getHeaders()['x-total-count'][0]);

        $byRole = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => 'developpeur 2']]);
        self::assertNotNull($byRole);
        self::assertSame(['Site 2'], array_column($byRole->toArray(), 'title'));
    }

    public function testColSiteCanBeSortedByClicks(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'query' => ['order' => ['nbClic' => 'asc']],
        ]);
        self::assertNotNull($response);

        self::assertSame(['Site 1', 'Site 2', 'Site 3'], array_column($response->toArray(), 'title'));
    }

    public static function provideGetSiteLocale(): Generator
    {
        yield 'English by default' => [[], 'Developer 3', 'Description 3'];
        yield 'French' => [['Accept-Language' => 'fr-FR,fr;q=0.9'], 'Développeur 3', 'Description 3'];
        yield 'Unsupported language' => [['Accept-Language' => 'de'], 'Developer 3', 'Description 3'];
    }

    /**
     * Une traduction absente retombe sur l'anglais : la description n'a pas de version française.
     */
    #[DataProvider('provideGetSiteLocale')]
    public function testGetSiteInTheRequestedLanguage(array $headers, string $role, string $description): void
    {
        $this->testSuccess(Request::METHOD_GET, self::ITEM, ['headers' => $headers], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'id' => SiteTestDataSeeder::ANCHOR_ID,
                'title' => SiteTestDataSeeder::ANCHOR_TITLE,
                'date' => '2013-06-15',
                'role' => $role,
                'description' => $description,
                'technologie' => 'PHP, SQL',
                'nbClic' => SiteTestDataSeeder::ANCHOR_CLICKS,
            ],
        ]);
    }

    public function testGetSiteShowsAnAdminThePublicationAndAllTranslations(): void
    {
        $result = $this->testSuccess(Request::METHOD_GET, self::UNPUBLISHED_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ADMIN_ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['published' => false],
        ]);

        self::assertSame(['en' => 'Developer 4', 'fr' => 'Développeur 4'], $result['translations']['role'] ?? null);
    }

    public static function provideHiddenUnpublishedSite(): Generator
    {
        yield 'Visitor' => [[]];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']]];
        yield 'Moderator' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']]];
    }

    #[DataProvider('provideHiddenUnpublishedSite')]
    public function testGetUnpublishedSiteIsHiddenFromNonAdmins(array $options): void
    {
        $this->testException(Request::METHOD_GET, self::UNPUBLISHED_ITEM, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    public function testPostSite(): void
    {
        $result = $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'headers' => ['Accept-Language' => 'fr'],
            'json' => $this->sitePayload(),
        ], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ADMIN_ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'title' => 'Radio Fréquence Atlantique',
                'slug' => 'radio-frequence-atlantique',
                'role' => 'Développeur',
                'nbClic' => 0,
                'published' => true,
                'imageUrl' => null,
            ],
        ]);

        self::assertIsString($result['id'] ?? null);
        self::assertResponseHeaderSame('Location', self::URL_API_OPE . '/' . $result['id']);
    }

    /** « œ » devient « oe » : un titre valide peut donner un slug deux fois plus long que lui. */
    public function testPostSiteWhoseTitleExpandsBeyondTheSlugColumn(): void
    {
        $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'json' => ['title' => str_repeat('œ', 100)] + $this->sitePayload(),
        ], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'slug' => str_repeat('oe', 64),
            ],
        ]);
    }

    public function testPostedSiteIsReadAtItsLocation(): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, ['json' => $this->sitePayload()] + $this->as($this->userAdmin));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());

        $posted = $response->toArray();

        self::assertSame($posted['createdAt'], $posted['updatedAt']);
        self::assertSame($posted, $this->ok(Request::METHOD_GET, $response->getHeaders()['location'][0], [], $this->userAdmin));
    }

    /**
     * Un site naît caché tant que l'administrateur ne dit pas de le publier.
     */
    public function testPostSiteWithoutPublicationStaysHidden(): void
    {
        $payload = $this->sitePayload();
        unset($payload['published']);

        $site = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => $payload], $this->userAdmin, Response::HTTP_CREATED);

        self::assertFalse($site['published']);
        $this->fails(Request::METHOD_GET, self::URL_API_OPE . '/' . $site['id'], Response::HTTP_NOT_FOUND);
        self::assertCount(SiteTestDataSeeder::PUBLISHED_COUNT, $this->ok(Request::METHOD_GET, self::URL_API_OPE));
    }

    /**
     * @param array<string, mixed> $changes
     * @param array<string, mixed> $expected
     */
    #[DataProvider('provideAcceptedPosts')]
    public function testPostSiteAccepts(array $changes, array $expected): void
    {
        $posted = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => $changes + $this->sitePayload()], $this->userAdmin, Response::HTTP_CREATED);
        $read = $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . $posted['id'], [], $this->userAdmin);

        self::assertSame($expected, array_intersect_key($read, $expected));
    }

    public static function provideAcceptedPosts(): Generator
    {
        yield 'Spaces around the texts' => [
            ['title' => '  Site 9  ', 'technologie' => ' PHP ', 'role' => ['en' => ' Developer ']],
            ['title' => 'Site 9', 'slug' => 'site-9', 'technologie' => 'PHP'],
        ];
        yield 'English only' => [
            ['role' => ['en' => 'Developer'], 'description' => ['en' => 'A radio.']],
            ['translations' => ['role' => ['en' => 'Developer'], 'description' => ['en' => 'A radio.']]],
        ];
        yield 'Shortest texts' => [
            ['title' => 'Al', 'technologie' => 'Go', 'role' => ['en' => 'QA'], 'description' => ['en' => 'Ok']],
            ['title' => 'Al', 'role' => 'QA', 'technologie' => 'Go', 'description' => 'Ok'],
        ];
        // Deux octets par caractère : les bornes comptent des caractères, en base aussi.
        $longest = ['title' => str_repeat('é', 100), 'technologie' => str_repeat('é', 200)];
        yield 'Longest texts, with accents' => [
            $longest + ['role' => ['en' => str_repeat('é', 200)], 'description' => ['en' => str_repeat('é', 1000)]],
            ['title' => $longest['title'], 'role' => str_repeat('é', 200), 'technologie' => $longest['technologie'], 'description' => str_repeat('é', 1000)],
        ];
        // Les espaces autour sont retirés : ils ne comptent pas dans la longueur.
        $spaced = static fn (int $length): string => ' ' . str_repeat('é', $length) . "\n";
        $url = 'https://www.example.com/' . str_repeat('a', 176);
        yield 'Longest texts, with spaces around' => [
            [
                'title' => $spaced(100),
                'url' => " {$url} ",
                'technologie' => $spaced(200),
                'role' => ['en' => $spaced(200), 'fr' => $spaced(200)],
                'description' => ['en' => $spaced(1000), 'fr' => $spaced(1000)],
            ],
            ['title' => $longest['title'], 'url' => $url, 'technologie' => $longest['technologie'], 'translations' => [
                'role' => ['en' => str_repeat('é', 200), 'fr' => str_repeat('é', 200)],
                'description' => ['en' => str_repeat('é', 1000), 'fr' => str_repeat('é', 1000)],
            ]],
        ];
        yield 'Url with a port, a query and a fragment' => [
            ['url' => 'http://www.example.com:8080/a?b=c#d'], ['url' => 'http://www.example.com:8080/a?b=c#d'],
        ];
        yield 'Title in another alphabet' => [['title' => '日本語サイト'], ['title' => '日本語サイト', 'slug' => 'ri-ben-yusaito']];
        yield 'Leap day' => [['date' => '2012-02-29'], ['date' => '2012-02-29']];
        // Tenus par le serveur : le client ne les choisit pas.
        yield 'Clicks, slug and dates of the client' => [
            ['nbClic' => 999, 'slug' => 'mine', 'imageUrl' => 'https://www.example.com/a.png'],
            ['slug' => 'radio-frequence-atlantique', 'nbClic' => 0],
        ];
    }

    public function testRefusedPostWritesNothing(): void
    {
        $this->fails(Request::METHOD_POST, self::URL_API_OPE, Response::HTTP_CONFLICT, [
            'json' => ['title' => SiteTestDataSeeder::ANCHOR_TITLE] + $this->sitePayload(),
        ], $this->userAdmin);

        self::assertCount(SiteTestDataSeeder::COUNT, $this->ok(Request::METHOD_GET, self::URL_API_OPE, [], $this->userAdmin));
    }

    /**
     * La première refusée par la validation HTTP, la seconde par le Domain : deux chemins de traduction.
     *
     * @param array<string, mixed> $changes
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testPostSiteIsRefusedInTheLanguageOfTheRequest(array $changes, int $code, string $detail): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, [
            'headers' => ['Accept-Language' => 'fr-FR,fr;q=0.9'],
            'json' => $changes + $this->sitePayload(),
        ] + $this->as($this->userAdmin));
        self::assertNotNull($response);

        self::assertSame($code, $response->getStatusCode());
        self::assertSame($detail, $response->toArray(false)['detail']);
    }

    public static function provideFrenchRefusals(): Generator
    {
        yield 'Validation' => [['title' => 'R'], Response::HTTP_UNPROCESSABLE_ENTITY, 'title: Le titre doit contenir au moins 2 caractères.'];
        yield 'Title without a letter or a digit' => [['title' => '!!!'], Response::HTTP_UNPROCESSABLE_ENTITY, 'Le titre ou le nom doit contenir au moins une lettre ou un chiffre.'];
        yield 'Domain' => [['title' => SiteTestDataSeeder::ANCHOR_TITLE], Response::HTTP_CONFLICT, 'Un site porte déjà ce titre.'];
    }

    public static function providePostSiteException(): Generator
    {
        $valid = self::staticSitePayload();
        $admin = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN']];
        $unprocessable = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'No token' => [['json' => $valid], Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'], 'json' => $valid], Response::HTTP_FORBIDDEN, null];
        yield 'Moderator' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER'], 'json' => $valid], Response::HTTP_FORBIDDEN, null];
        yield 'Empty' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => []],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'title: This value should not be blank.',
        ];
        yield 'Title too short' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['title' => 'R'] + $valid],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'title: The title must be at least 2 characters long.',
        ];
        yield 'Invalid url' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['url' => 'not an url at all'] + $valid],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'url: This value is not a valid URL.',
        ];
        yield 'Invalid date' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['date' => '2010-02-30'] + $valid],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'date: This value is not a valid date.',
        ];
        yield 'Missing English role' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['role' => ['fr' => 'Développeur']] + $valid],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'role[en]: This field is missing.',
        ];
        yield 'Unsupported language' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['description' => ['en' => 'A radio.', 'de' => 'Ein Radio.']] + $valid],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'description[de]: This field was not expected.',
        ];
        yield 'Title already used' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['title' => SiteTestDataSeeder::ANCHOR_TITLE] + $valid],
            Response::HTTP_CONFLICT,
            'A site already has this title.',
        ];
        yield 'Role is not an object' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['role' => 'Developer'] + $valid],
            Response::HTTP_BAD_REQUEST,
            null,
        ];

        foreach (['title', 'url', 'date', 'role', 'technologie', 'description'] as $field) {
            yield 'No ' . $field => [$admin + ['json' => array_diff_key($valid, [$field => true])], $unprocessable, $field . ': This value should not be blank.'];
        }

        $refused = [
            'Title too long' => [['title' => str_repeat('a', 101)], 'title: The title must be at most 100 characters long.'],
            'Blank title' => [['title' => '     '], 'title: This value should not be blank.'],
            'Title without a letter or a digit' => [['title' => '🎉🎉🎉'], 'The title or name must contain at least one letter or digit.'],
            'Blank technology' => [['technologie' => '     '], 'technologie: This value should not be blank.'],
            'Technology too short' => [['technologie' => 'C'], 'technologie: The technology must be at least 2 characters long.'],
            'Technology too long' => [['technologie' => str_repeat('a', 201)], 'technologie: The technology must be at most 200 characters long.'],
            'Role too short' => [['role' => ['en' => 'D']], 'role[en]: This value is too short.'],
            'Role too short without its spaces' => [['role' => ['en' => 'D   ']], 'role[en]: This value is too short.'],
            'Role too long' => [['role' => ['en' => str_repeat('a', 201)]], 'role[en]: This value is too long.'],
            'Role is a list' => [['role' => ['Developer']], 'role[en]: This field is missing.'],
            'Role of a language is a list' => [['role' => ['en' => ['Developer']]], 'role[en]: This value should be of type string.'],
            'Role is a number' => [['role' => ['en' => 12]], 'role[en]: This value should be of type string.'],
            'French role is a number' => [['role' => ['en' => 'Developer', 'fr' => 1.55]], 'role[fr]: This value should be of type string.'],
            'Description is a number' => [['description' => ['en' => 12]], 'description[en]: This value should be of type string.'],
            'Null French role' => [['role' => ['en' => 'Developer', 'fr' => null]], 'role[fr]: This value should not be blank.'],
            'Blank French role' => [['role' => ['en' => 'Developer', 'fr' => '    ']], 'role[fr]: This value should not be blank.'],
            'Description too long' => [['description' => ['en' => str_repeat('a', 1001)]], 'description[en]: This value is too long.'],
            // Le lien s'affiche sur le site : un `javascript:` s'y exécuterait au clic.
            'Script as url' => [['url' => 'javascript:alert(1)'], 'url: This value is not a valid URL.'],
            'Url that is not http' => [['url' => 'ftp://www.example.com'], 'url: This value is not a valid URL.'],
            'Url of the local host' => [['url' => 'http://localhost/abc'], 'url: This URL is missing a top-level domain.'],
            'Url of an IP address' => [['url' => 'http://192.168.0.1/a'], 'url: This URL is missing a top-level domain.'],
            'Url too long' => [['url' => 'https://www.example.com/' . str_repeat('a', 200)], 'url: The url must be at most 200 characters long.'],
            'Date with a time' => [['date' => '2010-12-09T10:00:00'], 'date: This value is not a valid date.'],
            'Date in French order' => [['date' => '09/12/2010'], 'date: This value is not a valid date.'],
        ];
        foreach ($refused as $name => [$changes, $message]) {
            yield $name => [$admin + ['json' => $changes + $valid], $unprocessable, $message];
        }

        // Deux titres que seule la ponctuation distingue donneraient le même slug.
        yield 'Title with the slug of another site' => [$admin + ['json' => ['title' => 'SITE 3 !'] + $valid], Response::HTTP_CONFLICT, 'A site already has this title.'];
        yield 'Publication is not a boolean' => [$admin + ['json' => ['published' => 'yes'] + $valid], Response::HTTP_BAD_REQUEST, null];
        yield 'Technology is null' => [$admin + ['json' => ['technologie' => null] + $valid], Response::HTTP_BAD_REQUEST, null];
        yield 'Malformed JSON' => [$admin + ['headers' => ['Content-Type' => 'application/json'], 'body' => '{"title":'], Response::HTTP_BAD_REQUEST, null];
    }

    #[DataProvider('providePostSiteException')]
    public function testPostSiteException(array $options, int $code, ?string $message): void
    {
        $this->testException(Request::METHOD_POST, self::URL_API_OPE, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public function testPatchSiteRenamesAndUnpublishes(): void
    {
        $this->testSuccess(Request::METHOD_PATCH, self::ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['title' => 'Nouveau titre', 'published' => false],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'title' => 'Nouveau titre',
                'slug' => 'nouveau-titre',
                'published' => false,
                'nbClic' => SiteTestDataSeeder::ANCHOR_CLICKS,
            ],
        ]);

        $this->testException(Request::METHOD_GET, self::ITEM, [], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $expected ce que la correction change dans la réponse
     */
    #[DataProvider('provideRevisions')]
    public function testPatchSiteChangesOnlyWhatItSends(array $payload, array $expected): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ITEM, [], $this->userAdmin);
        $patched = $this->patch($payload);

        self::assertGreaterThan(new DateTimeImmutable($this->anchorDate()), new DateTimeImmutable($patched['updatedAt']));
        self::assertEquals(['updatedAt' => $patched['updatedAt']] + $expected + $before, $patched);
        self::assertSame($patched, $this->ok(Request::METHOD_GET, self::ITEM, [], $this->userAdmin));
    }

    public static function provideRevisions(): Generator
    {
        $role = ['en' => 'Developer 3', 'fr' => 'Développeur 3'];
        $description = ['en' => 'Description 3'];

        yield 'Url' => [['url' => 'https://www.example.com'], ['url' => 'https://www.example.com']];
        yield 'Url with accents, and spaces around' => [['url' => ' https://www.exämple.com/été '], ['url' => 'https://www.exämple.com/été']];
        $url = 'https://www.example.com/' . str_repeat('a', 176);
        $short = str_repeat('b', 200);
        $long = str_repeat('b', 1000);
        yield 'Longest texts, with spaces around' => [
            [
                'title' => ' ' . str_repeat('b', 100) . ' ',
                'url' => " {$url} ",
                'technologie' => " {$short} ",
                'role' => ['en' => " {$short} ", 'fr' => " {$short} "],
                'description' => ['en' => " {$long}\n", 'fr' => " {$long}\n"],
            ],
            [
                'title' => str_repeat('b', 100),
                'slug' => str_repeat('b', 100),
                'url' => $url,
                'technologie' => $short,
                'role' => $short,
                'description' => $long,
                'translations' => ['role' => ['en' => $short, 'fr' => $short], 'description' => ['en' => $long, 'fr' => $long]],
            ],
        ];
        yield 'Date' => [['date' => '2020-02-29'], ['date' => '2020-02-29']];
        yield 'Technology' => [['technologie' => ' Symfony '], ['technologie' => 'Symfony']];
        yield 'Case of the title, same slug' => [['title' => 'SITE 3'], ['title' => 'SITE 3']];
        yield 'French description added' => [
            ['description' => ['en' => 'Description 3', 'fr' => 'Présentation 3']],
            ['translations' => ['role' => $role, 'description' => ['en' => 'Description 3', 'fr' => 'Présentation 3']]],
        ];
        // Un champ traduit est remplacé en entier : la langue omise disparaît.
        yield 'French role left out' => [
            ['role' => ['en' => 'Lead']],
            ['role' => 'Lead', 'translations' => ['role' => ['en' => 'Lead'], 'description' => $description]],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRevisionsWithoutChange')]
    public function testPatchSiteWithoutChangeKeepsTheUpdateDate(array $payload): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ITEM, [], $this->userAdmin);

        self::assertSame($this->anchorDate(), $before['updatedAt']);
        self::assertSame($before, $this->patch($payload));
    }

    public static function provideRevisionsWithoutChange(): Generator
    {
        yield 'Same title' => [['title' => SiteTestDataSeeder::ANCHOR_TITLE]];
        yield 'Already published' => [['published' => true]];
        yield 'Same role, languages in another order' => [['role' => ['fr' => 'Développeur 3', 'en' => 'Developer 3']]];
        // `null` vaut un champ absent : il ne vide rien.
        yield 'Null fields' => [['title' => null, 'role' => null, 'published' => null]];
        yield 'Clicks and slug of the client' => [['nbClic' => 1, 'slug' => 'mine']];
    }

    public function testPatchSitePublishesItForVisitors(): void
    {
        $this->fails(Request::METHOD_GET, self::UNPUBLISHED_ITEM, Response::HTTP_NOT_FOUND);

        $this->patch(['published' => true], self::UNPUBLISHED_ITEM);

        self::assertSame('Site 4', $this->ok(Request::METHOD_GET, self::UNPUBLISHED_ITEM)['title']);
        self::assertSame('Site 4', $this->ok(Request::METHOD_GET, self::URL_API_OPE)[0]['title']);
    }

    public function testRefusedPatchChangesNothing(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ITEM, [], $this->userAdmin);

        $this->fails(Request::METHOD_PATCH, self::ITEM, Response::HTTP_CONFLICT, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['title' => 'Site 1', 'technologie' => 'Symfony', 'published' => false],
        ], $this->userAdmin);

        self::assertSame($before, $this->ok(Request::METHOD_GET, self::ITEM, [], $this->userAdmin));
    }

    /**
     * Une correction partielle s'envoie en merge-patch : le JSON ordinaire est refusé, pas interprété.
     */
    public function testPatchSiteOnlyAcceptsMergePatch(): void
    {
        $this->fails(Request::METHOD_PATCH, self::ITEM, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['technologie' => 'Symfony'],
        ], $this->userAdmin);
    }

    public static function providePatchSiteException(): Generator
    {
        $admin = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN']];
        $unprocessable = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN, null];
        yield 'Empty title' => [$admin + ['json' => ['title' => '']], $unprocessable, 'title: The title must be at least 2 characters long.'];
        yield 'Blank title' => [$admin + ['json' => ['title' => '     ']], $unprocessable, 'title: The title must be at least 2 characters long.'];
        yield 'Invalid url' => [$admin + ['json' => ['url' => 'javascript:alert(1)']], $unprocessable, 'url: This value is not a valid URL.'];
        yield 'Invalid date' => [$admin + ['json' => ['date' => '2021-02-29']], $unprocessable, 'date: This value is not a valid date.'];
        yield 'Empty date' => [$admin + ['json' => ['date' => '']], $unprocessable, 'is not a valid YYYY-MM-DD date.'];
        yield 'French role only' => [$admin + ['json' => ['role' => ['fr' => 'Développeur']]], $unprocessable, 'role[en]: This field is missing.'];
        yield 'Role is a number' => [$admin + ['json' => ['role' => ['en' => 12]]], $unprocessable, 'role[en]: This value should be of type string.'];
        yield 'Description is a number' => [$admin + ['json' => ['description' => ['en' => 12]]], $unprocessable, 'description[en]: This value should be of type string.'];
        yield 'Empty role' => [$admin + ['json' => ['role' => []]], $unprocessable, 'role[en]: This field is missing.'];
        yield 'Unsupported language' => [$admin + ['json' => ['description' => ['en' => 'A site.', 'de' => 'Eine Seite.']]], $unprocessable, 'description[de]: This field was not expected.'];
        yield 'Publication is not a boolean' => [$admin + ['json' => ['published' => 'false']], Response::HTTP_BAD_REQUEST, null];
        yield 'No token' => [[], Response::HTTP_UNAUTHORIZED, null];
        yield 'Moderator' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']], Response::HTTP_FORBIDDEN, null];
        yield 'Technology too long' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['technologie' => str_repeat('a', 201)]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'technologie: The technology must be at most 200 characters long.',
        ];
        yield 'Title of another site' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'], 'json' => ['title' => 'Site 1']],
            Response::HTTP_CONFLICT,
            'A site already has this title.',
        ];
    }

    #[DataProvider('providePatchSiteException')]
    public function testPatchSiteException(array $options, int $code, ?string $message): void
    {
        $options['headers'] = ['Content-Type' => self::MERGE_PATCH];
        $options['json'] ??= ['technologie' => 'Symfony'];

        $this->testException(Request::METHOD_PATCH, self::ITEM, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public function testDeleteSiteRemovesItsImage(): void
    {
        $imageUrl = $this->uploadImage(self::ITEM)['imageUrl'] ?? null;
        self::assertIsString($imageUrl);
        $imageName = basename($imageUrl);
        self::assertTrue(InMemorySiteImageStorage::has($imageName));

        $this->testSuccess(Request::METHOD_DELETE, self::ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
        ], Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemorySiteImageStorage::has($imageName));
        $this->testException(Request::METHOD_GET, self::ITEM, [], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    public function testDeletedSiteIsGoneEverywhere(): void
    {
        $this->ok(Request::METHOD_DELETE, self::ITEM, [], $this->userAdmin, Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_GET, self::ITEM, Response::HTTP_NOT_FOUND, [], $this->userAdmin);
        $this->fails(Request::METHOD_DELETE, self::ITEM, Response::HTTP_NOT_FOUND, [], $this->userAdmin);
        self::assertSame(['Site 2', 'Site 1'], array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE), 'title'));
    }

    public static function provideAdminOnly(): Generator
    {
        yield 'Delete as member' => [Request::METHOD_DELETE, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN];
        yield 'Image as moderator' => [Request::METHOD_POST, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']], Response::HTTP_FORBIDDEN];
        yield 'Delete without token' => [Request::METHOD_DELETE, [], Response::HTTP_UNAUTHORIZED];
        yield 'Delete as moderator' => [Request::METHOD_DELETE, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']], Response::HTTP_FORBIDDEN];
        yield 'Image without token' => [Request::METHOD_POST, [], Response::HTTP_UNAUTHORIZED];
        yield 'Image as member' => [Request::METHOD_POST, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN];
    }

    #[DataProvider('provideAdminOnly')]
    public function testAdminOnly(string $method, array $options, int $code): void
    {
        $uri = self::ITEM;
        if (Request::METHOD_POST === $method) {
            // Sans corps multipart, la négociation de contenu répondrait 415 avant la sécurité.
            $uri .= '/image';
            $options += $this->imageUpload(base64_decode(self::PNG, true));
        }

        $this->testException($method, $uri, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => null,
        ]);
    }

    public function testPostImageReplacesThePreviousOne(): void
    {
        $first = $this->uploadImage(self::ITEM);
        $second = $this->uploadImage(self::ITEM);

        self::assertIsString($first['imageUrl'] ?? null);
        self::assertIsString($second['imageUrl'] ?? null);
        self::assertMatchesRegularExpression('#^/uploads/images/community/site/[a-z0-9]{32}\.png$#', $second['imageUrl']);
        self::assertFalse(InMemorySiteImageStorage::has(basename($first['imageUrl'])));
        self::assertTrue(InMemorySiteImageStorage::has(basename($second['imageUrl'])));
    }

    /**
     * Le nom et le type annoncés par le client ne comptent pas : le contenu décide de l'extension.
     */
    public function testPostImageTrustsTheContentAndNotTheClient(): void
    {
        $site = $this->ok(Request::METHOD_POST, self::ITEM . '/image', $this->imageUpload(self::png(), 'shell.php', 'image/jpeg'), $this->userAdmin);

        self::assertMatchesRegularExpression('#/[a-z0-9]{32}\.png$#', $site['imageUrl']);
        self::assertSame($site['imageUrl'], $this->ok(Request::METHOD_GET, self::ITEM)['imageUrl']);
    }

    public function testPostImageAcceptsTheLargestDimensions(): void
    {
        $this->ok(Request::METHOD_POST, self::ITEM . '/image', $this->imageUpload(self::png(1280, 960)), $this->userAdmin);
    }

    #[DataProvider('provideRefusedImages')]
    public function testRefusedImageKeepsThePreviousOne(string $contents, string $message): void
    {
        $this->fails(Request::METHOD_POST, self::ITEM . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, $this->imageUpload($contents), $this->userAdmin, $message);

        self::assertStringEndsWith(SiteTestDataSeeder::ANCHOR_IMAGE, $this->ok(Request::METHOD_GET, self::ITEM)['imageUrl']);
    }

    public static function provideRefusedImages(): Generator
    {
        yield 'Not an image' => ['not an image', 'Please upload a valid image (PNG or JPEG)'];
        yield 'Gif' => [base64_decode('R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==', true), 'image/gif'];
        // Un SVG peut porter un script, exécuté dans le navigateur de qui l'ouvre.
        yield 'Svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'];
        yield 'Empty file' => ['', 'Please upload an image.'];
        yield 'Too heavy' => [self::png() . str_repeat("\0", 2 * 1024 * 1024), 'The image must be at most 2097152 bytes.'];
        yield 'Too wide' => [self::png(1281, 960), 'The image must be at most 1280x960 pixels.'];
        yield 'Too high' => [self::png(1280, 961), 'The image must be at most 1280x960 pixels.'];
    }

    public function testPostImageWithoutAFile(): void
    {
        $this->fails(Request::METHOD_POST, self::ITEM . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
        ], $this->userAdmin, 'imageFile: Please upload an image.');
    }

    public function testPostImageIgnoresAnUnknownFieldSentAsAnArray(): void
    {
        $options = $this->imageUpload(self::png());
        $options['extra']['parameters'] = ['foo' => ['a' => 'x']];

        $this->ok(Request::METHOD_POST, self::ITEM . '/image', $options, $this->userAdmin);
    }

    public function testPostImageOfAnUnknownSite(): void
    {
        $this->fails(Request::METHOD_POST, self::UNKNOWN_ITEM . '/image', Response::HTTP_NOT_FOUND, $this->imageUpload(self::png()), $this->userAdmin);
    }

    public function testIncrementCountsAClickAnonymously(): void
    {
        $response = $this->request(Request::METHOD_PATCH, self::ITEM . '/increment', [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
        ]);
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $site = $this->request(Request::METHOD_GET, self::ITEM, [
            'auth_bearer' => $this->getToken($this->userAdmin),
        ]);
        self::assertNotNull($site);
        self::assertSame(SiteTestDataSeeder::ANCHOR_CLICKS + 1, $site->toArray()['nbClic']);
    }

    /**
     * Chaque appel compte un clic et un seul, quoi que dise le corps, et ne passe pas pour une
     * correction du site.
     */
    public function testIncrementIgnoresItsBodyAndKeepsTheUpdateDate(): void
    {
        foreach (['{"nbClic":500}', '{'] as $body) {
            $this->ok(Request::METHOD_PATCH, self::ITEM . '/increment', [
                'headers' => ['Content-Type' => self::MERGE_PATCH],
                'body' => $body,
            ], null, Response::HTTP_NO_CONTENT);
        }

        $site = $this->ok(Request::METHOD_GET, self::ITEM);
        self::assertSame(SiteTestDataSeeder::ANCHOR_CLICKS + 2, $site['nbClic']);
        self::assertSame($this->anchorDate(), $site['updatedAt']);
    }

    public static function provideNotFound(): Generator
    {
        $admin = self::PLACEHOLDERS['TOKENS']['ADMIN'];
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['technologie' => 'Symfony']];
        $increment = ['headers' => ['Content-Type' => self::MERGE_PATCH]];

        yield 'Get unknown' => [Request::METHOD_GET, self::UNKNOWN_ITEM, []];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM, ['auth_bearer' => $admin, ...$patch]];
        yield 'Delete unknown' => [Request::METHOD_DELETE, self::UNKNOWN_ITEM, ['auth_bearer' => $admin]];
        yield 'Increment unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM . '/increment', $increment];
        yield 'Increment unpublished as admin' => [Request::METHOD_PATCH, self::UNPUBLISHED_ITEM . '/increment', ['auth_bearer' => $admin, ...$increment]];
        yield 'Increment unpublished' => [Request::METHOD_PATCH, self::UNPUBLISHED_ITEM . '/increment', $increment];
        yield 'Get invalid id' => [Request::METHOD_GET, self::INVALID_ITEM, []];
        yield 'Delete invalid id' => [Request::METHOD_DELETE, self::INVALID_ITEM, ['auth_bearer' => $admin]];
    }

    #[DataProvider('provideNotFound')]
    public function testNotFound(string $method, string $uri, array $options): void
    {
        $this->testException($method, $uri, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    /**
     * Deux envois simultanés remplaceraient sinon la même image : l'un des deux nouveaux fichiers resterait
     * stocké pour toujours, comme celui envoyé pendant la suppression.
     */
    #[TestWith([Request::METHOD_POST])]
    #[TestWith([Request::METHOD_DELETE])]
    public function testASiteIsLockedWhileItsFileChanges(string $method): void
    {
        self::assertFalse($this->hasLockedARowOf('portfolio_site'));

        if (Request::METHOD_POST === $method) {
            $this->ok($method, self::ITEM . '/image', $this->imageUpload(self::png()), $this->userAdmin);
        } else {
            $this->ok($method, self::ITEM, [], $this->userAdmin, Response::HTTP_NO_CONTENT);
        }

        self::assertTrue($this->hasLockedARowOf('portfolio_site'));
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadImage(string $item): array
    {
        $result = $this->testSuccess(Request::METHOD_POST, $item . '/image', [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
        ] + $this->imageUpload(base64_decode(self::PNG, true)), Response::HTTP_OK);

        return $result ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function imageUpload(string $contents, string $name = 'site.png', string $mimeType = 'image/png'): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['imageFile' => new UploadedFile($this->tempFile($contents), $name, $mimeType, null, true)]],
        ];
    }

    /**
     * L'image de test, dont l'en-tête annonce ces dimensions : `getimagesize()` ne lit que lui.
     */
    private static function png(int $width = 1, int $height = 1): string
    {
        return substr_replace(base64_decode(self::PNG, true), pack('NN', $width, $height), 16, 8);
    }

    private function anchorDate(): string
    {
        return (new DateTimeImmutable(SiteTestDataSeeder::ANCHOR_DATE))->format(DateTimeInterface::ATOM);
    }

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
            self::assertStringContainsString($message, (string) $response->toArray(false)['detail']);
        }
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<int|string, mixed>
     */
    private function patch(array $payload, string $item = self::ITEM): array
    {
        return $this->ok(Request::METHOD_PATCH, $item, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], $this->userAdmin);
    }

    /**
     * @return array<string, string>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'site-api-');
        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function sitePayload(): array
    {
        return self::staticSitePayload();
    }

    /**
     * @return array<string, mixed>
     */
    private static function staticSitePayload(): array
    {
        return [
            'title' => 'Radio Fréquence Atlantique',
            'url' => 'https://www.rfaradio.fr',
            'date' => '2010-12-09',
            'role' => ['en' => 'Developer', 'fr' => 'Développeur'],
            'technologie' => 'PHP, SQL, Javascript',
            'description' => ['en' => 'A radio.', 'fr' => 'Une radio.'],
            'published' => true,
        ];
    }
}
