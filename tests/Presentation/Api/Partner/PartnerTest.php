<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Partner;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Infrastructure\Double\Storage\InMemoryPartnerImageStorage;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

/**
 * Contrat de `/api/partners` de l'API en_develop_v2, aux écarts près que décrit `PartnerResource`.
 *
 * `user_member` a proposé les partenaires du jeu de données, `user_member_1` est un autre membre.
 */
final class PartnerTest extends BaseTest
{
    protected const string URL_API_OPE = self::URL_API . 'community/partners';

    private const string OWNER = 'user_member';

    private const string ITEM = self::URL_API_OPE . '/' . PartnerTestDataSeeder::ANCHOR_ID;

    private const string PENDING_ITEM = self::URL_API_OPE . '/' . PartnerTestDataSeeder::PENDING_ID;

    private const string UNKNOWN_ITEM = self::URL_API_OPE . '/550e8400-e29b-41d4-a716-446655440099';

    private const string INVALID_ITEM = self::URL_API_OPE . '/invalid-uuid';

    private const string NAMED_OWNER = '550e8400-e29b-41d4-a716-446655440077';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array COLLECTION_SERIALIZATION = [
        // `imageUrl` est omis quand il est nul (`skip_null_values` d'API Platform).
        'hasKey' => ['id', 'title', 'slug', 'nbClic', 'createdAt'],
        'hasNotKey' => ['url', 'description', 'published', 'userAccountId', 'translations', 'updatedAt'],
    ];

    private const array ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'slug', 'url', 'description', 'nbClic', 'imageUrl', 'createdAt', 'updatedAt'],
        'hasNotKey' => ['published', 'userAccountId', 'translations'],
    ];

    private const array OWNER_ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'url', 'description', 'published'],
        'hasNotKey' => ['userAccountId', 'translations'],
    ];

    private const array ADMIN_ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'title', 'published', 'userAccountId', 'translations', 'description'],
    ];

    private const array PAYLOAD = [
        'title' => 'Café Crème',
        'url' => 'https://www.cafe-creme.fr',
        'description' => ['en' => 'A coffee shop.', 'fr' => 'Un café.'],
    ];

    /** PNG 1x1, valide pour `getimagesize()`. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/wcAAwAB/8z9R5UAAAAASUVORK5CYII=';

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemoryPartnerImageStorage::reset();

        parent::setUp();
    }

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $partners = $container->get(PartnerRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$partners instanceof PartnerRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Partner test data services not found.');
        }

        new PartnerTestDataSeeder($partners, $transactional)->seed($this->userIdOf(self::OWNER));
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

    public static function provideColPartner(): Generator
    {
        $assertions = [BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION];

        yield 'Normal' => [[], $assertions];

        yield 'Pagin' => [
            ['query' => self::generateQuery(['page' => 2, 'ipp' => self::PAGIN_IPP])],
            $assertions,
        ];

        yield 'Order' => [
            ['query' => self::generateQuery(['filters' => [['filter' => 'order', 'field' => 'title', 'sort' => 'DESC']]])],
            $assertions,
        ];
    }

    #[DataProvider('provideColPartner')]
    public function testColPartner(array $options, array $asserts): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, $options, Response::HTTP_OK, $asserts);
    }

    public static function provideReaders(): Generator
    {
        $published = ['Partner 3', 'Partner 2', 'Partner 1'];

        yield 'Visitor' => [null, [], $published];
        yield 'Visitor asking for pending ones' => [null, ['published' => 'false'], []];
        yield 'Another member' => ['user_member_1', [], $published];
        yield 'Moderator' => ['user_moder', [], $published];
        yield 'Owner' => [self::OWNER, [], [PartnerTestDataSeeder::PENDING_TITLE, ...$published]];
        yield 'Owner asking for pending ones' => [self::OWNER, ['published' => 'false'], [PartnerTestDataSeeder::PENDING_TITLE]];
        yield 'Administrator' => ['user_admin', [], [PartnerTestDataSeeder::ORPHAN_TITLE, PartnerTestDataSeeder::PENDING_TITLE, ...$published]];
        yield 'Visitor searching for a pending one' => [null, ['q' => PartnerTestDataSeeder::PENDING_TITLE], []];
        yield 'Owner searching for a pending one' => [self::OWNER, ['q' => strtoupper(PartnerTestDataSeeder::PENDING_TITLE)], [PartnerTestDataSeeder::PENDING_TITLE]];
        yield 'Visitor searching in the description' => [null, ['q' => 'PRESENTATION'], ['Partner 3']];
        yield 'Administrator asking for pending ones' => [
            'user_admin',
            ['published' => 'false'],
            [PartnerTestDataSeeder::ORPHAN_TITLE, PartnerTestDataSeeder::PENDING_TITLE],
        ];
    }

    /**
     * Les plus cliqués d'abord. Le total suit ce que le lecteur voit : il ne trahit pas les
     * partenaires en attente.
     *
     * @param list<string> $expectedTitles
     */
    #[DataProvider('provideReaders')]
    public function testColPartnerShowsEachReaderWhatHeMaySee(?string $username, array $query, array $expectedTitles): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => $query] + $this->as($username));

        self::assertNotNull($response);
        self::assertSame($expectedTitles, array_column($response->toArray(), 'title'));
        self::assertSame((string) count($expectedTitles), $response->getHeaders()['x-total-count'][0]);
    }

    public function testColPartnerShowsTheImageUrlAndTellsTheOwnerWhatIsPending(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, $this->as(self::OWNER));

        self::assertNotNull($response);
        $items = $response->toArray();
        self::assertFalse($items[0]['published']);
        self::assertArrayNotHasKey('userAccountId', $items[0]);
        self::assertTrue($items[1]['published']);
        self::assertSame('/uploads/images/community/partner/' . PartnerTestDataSeeder::ANCHOR_IMAGE, $items[1]['imageUrl']);
    }

    public function testColPartnerCanBeSortedByTitle(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'query' => ['order' => ['title' => 'asc']],
        ]);

        self::assertNotNull($response);
        self::assertSame(['Partner 1', 'Partner 2', 'Partner 3'], array_column($response->toArray(), 'title'));
    }

    public static function provideGetPartnerLocale(): Generator
    {
        yield 'English by default' => [[], 'Description 3'];
        yield 'French' => [['Accept-Language' => 'fr-FR,fr;q=0.9'], 'Présentation 3'];
        yield 'Unsupported language' => [['Accept-Language' => 'de'], 'Description 3'];
    }

    #[DataProvider('provideGetPartnerLocale')]
    public function testGetPartnerInTheRequestedLanguage(array $headers, string $description): void
    {
        $this->testSuccess(Request::METHOD_GET, self::ITEM, ['headers' => $headers], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'id' => PartnerTestDataSeeder::ANCHOR_ID,
                'title' => PartnerTestDataSeeder::ANCHOR_TITLE,
                'url' => 'https://www.partner-3.example.com',
                'description' => $description,
                'nbClic' => PartnerTestDataSeeder::ANCHOR_CLICKS,
            ],
        ]);
    }

    public function testGetPendingPartnerAsItsOwner(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::PENDING_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::OWNER_ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['published' => false],
        ]);
    }

    public function testGetPendingPartnerAsAnAdministratorShowsTheOwnerAndAllTranslations(): void
    {
        $result = $this->testSuccess(Request::METHOD_GET, self::PENDING_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ADMIN_ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'published' => false,
                'userAccountId' => $this->userIdOf(self::OWNER),
            ],
        ]);

        self::assertSame(['en' => 'Description 4'], $result['translations']['description'] ?? null);
    }

    public static function provideStrangersToThePendingPartner(): Generator
    {
        yield 'Visitor' => [[]];
        yield 'Another member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER_1']]];
        yield 'Moderator' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']]];
    }

    #[DataProvider('provideStrangersToThePendingPartner')]
    public function testGetPendingPartnerDoesNotExistForTheOthers(array $options): void
    {
        $this->assertNotFound(Request::METHOD_GET, self::PENDING_ITEM, $options);
    }

    /**
     * Le corps tente de publier et de désigner un autre propriétaire : ni l'un ni l'autre n'a d'effet.
     */
    public function testPostPartnerAsAMemberIsPendingAndOwnedByItsAuthor(): void
    {
        $result = $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER_1'],
            'headers' => ['Accept-Language' => 'fr'],
            'json' => ['userAccountId' => self::NAMED_OWNER, 'published' => true] + self::PAYLOAD,
        ], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::OWNER_ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'title' => 'Café Crème',
                'slug' => 'cafe-creme',
                'description' => 'Un café.',
                'nbClic' => 0,
                'published' => false,
                'imageUrl' => null,
            ],
        ]);

        self::assertIsString($result['id'] ?? null);
        $item = self::URL_API_OPE . '/' . $result['id'];
        self::assertResponseHeaderSame('Location', $item);

        $seenByAdmin = $this->request(Request::METHOD_GET, $item, $this->as('user_admin'));
        self::assertNotNull($seenByAdmin);
        self::assertSame($this->userIdOf('user_member_1'), $seenByAdmin->toArray()['userAccountId']);
        $this->assertNotFound(Request::METHOD_GET, $item, []);
    }

    public function testPostPartnerAsAnAdministratorNamesTheOwner(): void
    {
        $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'json' => ['userAccountId' => self::NAMED_OWNER] + self::PAYLOAD,
        ], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['userAccountId' => self::NAMED_OWNER, 'published' => false],
        ]);
    }

    public static function providePostPartnerException(): Generator
    {
        $member = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']];
        $admin = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN']];
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'No token' => [['json' => self::PAYLOAD], Response::HTTP_UNAUTHORIZED, null];
        yield 'Administrator without owner' => [$admin + ['json' => self::PAYLOAD], $invalid, 'The owner of the partner is required.'];
        yield 'Owner is not an identifier' => [
            $admin + ['json' => ['userAccountId' => 'venom'] + self::PAYLOAD],
            $invalid,
            'userAccountId: This value is not a valid UUID.',
        ];
        yield 'Empty' => [$member + ['json' => []], $invalid, 'title: This value should not be blank.'];
        yield 'Title too short' => [
            $member + ['json' => ['title' => 'R'] + self::PAYLOAD],
            $invalid,
            'title: The title must be at least 2 characters long.',
        ];
        yield 'Invalid url' => [$member + ['json' => ['url' => 'not an url at all'] + self::PAYLOAD], $invalid, 'url: This value is not a valid URL.'];
        yield 'Url too long' => [
            $member + ['json' => ['url' => 'https://www.example.com/' . str_repeat('a', 80)] + self::PAYLOAD],
            $invalid,
            'url: The url must be at most 100 characters long.',
        ];
        yield 'Missing English description' => [
            $member + ['json' => ['description' => ['fr' => 'Un café.']] + self::PAYLOAD],
            $invalid,
            'description[en]: This field is missing.',
        ];
        yield 'Unsupported language' => [
            $member + ['json' => ['description' => ['en' => 'A coffee shop.', 'de' => 'Ein Café.']] + self::PAYLOAD],
            $invalid,
            'description[de]: This field was not expected.',
        ];
        yield 'Title already used' => [
            $member + ['json' => ['title' => PartnerTestDataSeeder::ANCHOR_TITLE] + self::PAYLOAD],
            Response::HTTP_CONFLICT,
            'A partner already has this title.',
        ];
        yield 'Description is a number' => [
            $member + ['json' => ['description' => ['en' => 12]] + self::PAYLOAD],
            $invalid,
            'description[en]: This value should be of type string.',
        ];
        yield 'Description is not an object' => [
            $member + ['json' => ['description' => 'A coffee shop.'] + self::PAYLOAD],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
    }

    #[DataProvider('providePostPartnerException')]
    public function testPostPartnerException(array $options, int $code, ?string $message): void
    {
        $this->testException(Request::METHOD_POST, self::URL_API_OPE, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public function testPatchPartnerPublishesThePendingOneOnceIllustrated(): void
    {
        $this->uploadImage(self::PENDING_ITEM);

        $this->testSuccess(Request::METHOD_PATCH, self::PENDING_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['title' => 'Nouveau titre', 'published' => true],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'title' => 'Nouveau titre',
                'slug' => 'nouveau-titre',
                'published' => true,
                'userAccountId' => $this->userIdOf(self::OWNER),
            ],
        ]);

        $seenByVisitors = $this->request(Request::METHOD_GET, self::PENDING_ITEM);
        self::assertNotNull($seenByVisitors);
        self::assertSame('Nouveau titre', $seenByVisitors->toArray()['title']);
    }

    /**
     * Le pendant de l'ancien champ « Utilisateur » de l'admin : l'ancien propriétaire perd la vue
     * sur le partenaire en attente, le nouveau la gagne.
     */
    public function testPatchPartnerHandsItOverToAnotherOwner(): void
    {
        $newOwnerId = $this->userIdOf('user_member_1');

        $this->testSuccess(Request::METHOD_PATCH, self::PENDING_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['userAccountId' => $newOwnerId],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'published' => false,
                'userAccountId' => $newOwnerId,
            ],
        ]);

        $this->testSuccess(Request::METHOD_GET, self::PENDING_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER_1'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['published' => false],
        ]);
        $this->assertNotFound(Request::METHOD_GET, self::PENDING_ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'],
        ]);
    }

    public static function providePatchPartnerException(): Generator
    {
        yield 'Title of another partner' => [['title' => 'Partner 1'], Response::HTTP_CONFLICT, 'A partner already has this title.'];
        yield 'Without image' => [['published' => true], Response::HTTP_CONFLICT, 'A partner cannot be published without an image.', self::PENDING_ITEM];
        yield 'Title too long' => [
            ['title' => str_repeat('a', 101)],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'title: The title must be at most 100 characters long.',
        ];
        yield 'Description is a number' => [
            ['description' => ['en' => 12]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'description[en]: This value should be of type string.',
        ];
        yield 'Owner that is not an account id' => [
            ['userAccountId' => 'not-a-uuid'],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'userAccountId: This value is not a valid UUID.',
        ];
    }

    #[DataProvider('providePatchPartnerException')]
    public function testPatchPartnerException(array $payload, int $code, string $message, string $item = self::ITEM): void
    {
        $this->testException(Request::METHOD_PATCH, $item, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public static function provideAdministratorOperations(): Generator
    {
        $operations = [
            'Patch' => [Request::METHOD_PATCH, self::PENDING_ITEM],
            'Delete' => [Request::METHOD_DELETE, self::PENDING_ITEM],
        ];

        foreach ($operations as $name => [$method, $uri]) {
            yield $name . ' without token' => [$method, $uri, [], Response::HTTP_UNAUTHORIZED];
            yield $name . ' as its owner' => [$method, $uri, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN];
            yield $name . ' as moderator' => [$method, $uri, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']], Response::HTTP_FORBIDDEN];
        }
    }

    /**
     * Le propriétaire compris : une fois proposé, son partenaire ne lui appartient plus que pour le voir
     * et l'illustrer.
     */
    #[DataProvider('provideAdministratorOperations')]
    public function testOnlyAnAdministratorTouchesAPartner(string $method, string $uri, array $options, int $code): void
    {
        $options += match ($method) {
            Request::METHOD_PATCH => ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['published' => true]],
            default => [],
        };

        $this->testException($method, $uri, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => null,
        ]);
    }

    public function testDeletePartnerRemovesItsImage(): void
    {
        $imageUrl = $this->uploadImage()['imageUrl'] ?? null;
        self::assertIsString($imageUrl);
        self::assertTrue(InMemoryPartnerImageStorage::has(basename($imageUrl)));

        $this->testSuccess(Request::METHOD_DELETE, self::ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
        ], Response::HTTP_NO_CONTENT);

        self::assertFalse(InMemoryPartnerImageStorage::has(basename($imageUrl)));
        $this->assertNotFound(Request::METHOD_GET, self::ITEM, []);
    }

    public function testPostImageReplacesThePreviousOne(): void
    {
        $first = $this->uploadImage()['imageUrl'] ?? null;
        $second = $this->uploadImage()['imageUrl'] ?? null;

        self::assertIsString($first);
        self::assertIsString($second);
        self::assertMatchesRegularExpression('#^/uploads/images/community/partner/[a-z0-9]{32}\.png$#', $second);
        self::assertFalse(InMemoryPartnerImageStorage::has(basename($first)));
        self::assertTrue(InMemoryPartnerImageStorage::has(basename($second)));
    }

    public function testPostImageLetsTheOwnerIllustrateHisPendingPartner(): void
    {
        $item = $this->uploadImage(self::PENDING_ITEM, 'MEMBER');

        self::assertFalse($item['published'] ?? null);
        self::assertIsString($item['imageUrl'] ?? null);
        self::assertTrue(InMemoryPartnerImageStorage::has(basename($item['imageUrl'])));
    }

    public static function provideRefusedImageUploads(): Generator
    {
        yield 'Without token' => [self::PENDING_ITEM, [], Response::HTTP_UNAUTHORIZED, null];
        yield 'Pending, as another member' => [self::PENDING_ITEM, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']], Response::HTTP_NOT_FOUND, 'Partner not found.'];
        yield 'Published, as its owner' => [self::ITEM, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN, 'Only the administrator can change the image of a published partner.'];
    }

    #[DataProvider('provideRefusedImageUploads')]
    public function testPostImageException(string $item, array $options, int $code, ?string $message): void
    {
        $this->testException(Request::METHOD_POST, $item . '/image', $options + $this->imageUpload(base64_decode(self::PNG, true)), [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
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

        $partner = $this->request(Request::METHOD_GET, self::ITEM);
        self::assertNotNull($partner);
        self::assertSame(PartnerTestDataSeeder::ANCHOR_CLICKS + 1, $partner->toArray()['nbClic']);
    }

    public static function provideNotFound(): Generator
    {
        $admin = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN']];
        $increment = ['headers' => ['Content-Type' => self::MERGE_PATCH]];
        $patch = $admin + $increment + ['json' => ['published' => true]];

        yield 'Get unknown' => [Request::METHOD_GET, self::UNKNOWN_ITEM, []];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM, $patch];
        yield 'Delete unknown' => [Request::METHOD_DELETE, self::UNKNOWN_ITEM, $admin];
        yield 'Increment unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM . '/increment', $increment];
        yield 'Increment pending' => [Request::METHOD_PATCH, self::PENDING_ITEM . '/increment', $increment];
        yield 'Get invalid id' => [Request::METHOD_GET, self::INVALID_ITEM, []];
        yield 'Delete invalid id' => [Request::METHOD_DELETE, self::INVALID_ITEM, $admin];
    }

    #[DataProvider('provideNotFound')]
    public function testNotFound(string $method, string $uri, array $options): void
    {
        $this->assertNotFound($method, $uri, $options);
    }

    private function assertNotFound(string $method, string $uri, array $options): void
    {
        $this->testException($method, $uri, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadImage(string $item = self::ITEM, string $as = 'ADMIN'): array
    {
        return $this->testSuccess(Request::METHOD_POST, $item . '/image', [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS'][$as],
        ] + $this->imageUpload(base64_decode(self::PNG, true)), Response::HTTP_OK) ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function imageUpload(string $contents): array
    {
        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['imageFile' => new UploadedFile($this->tempFile($contents), 'partner.png', 'image/png', null, true)]],
        ];
    }

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'partner-api-');
        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }
}
