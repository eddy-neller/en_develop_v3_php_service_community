<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Portfolio;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemorySiteImageStorage;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public static function provideColSite(): Generator
    {
        $assertions = [BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION];

        yield 'Normal' => [[], $assertions];
        yield 'Pagin' => [
            ['query' => self::generateQuery(['page' => 2, 'ipp' => self::PAGIN_IPP])],
            $assertions,
        ];
        yield 'Order' => [
            ['query' => self::generateQuery(['filters' => [['filter' => 'order', 'field' => 'nbClic', 'sort' => 'DESC']]])],
            $assertions,
        ];
    }

    #[DataProvider('provideColSite')]
    public function testColSite(array $options, array $asserts): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, $options, Response::HTTP_OK, $asserts);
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

    public static function providePostSiteException(): Generator
    {
        $valid = self::staticSitePayload();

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

    public static function providePatchSiteException(): Generator
    {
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

    public static function provideAdminOnly(): Generator
    {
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

    public function testPostImageRejectsAFileThatIsNotAnImage(): void
    {
        $this->testException(Request::METHOD_POST, self::ITEM . '/image', [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
        ] + $this->imageUpload('not an image'), [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_UNPROCESSABLE_ENTITY,
            'message' => null,
        ]);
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

    public static function provideNotFound(): Generator
    {
        $admin = self::PLACEHOLDERS['TOKENS']['ADMIN'];
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['technologie' => 'Symfony']];
        $increment = ['headers' => ['Content-Type' => self::MERGE_PATCH]];

        yield 'Get unknown' => [Request::METHOD_GET, self::UNKNOWN_ITEM, []];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM, ['auth_bearer' => $admin, ...$patch]];
        yield 'Delete unknown' => [Request::METHOD_DELETE, self::UNKNOWN_ITEM, ['auth_bearer' => $admin]];
        yield 'Increment unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM . '/increment', $increment];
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
    private function imageUpload(string $contents): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['imageFile' => new UploadedFile($this->tempFile($contents), 'site.png', 'image/png', null, true)]],
        ];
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
