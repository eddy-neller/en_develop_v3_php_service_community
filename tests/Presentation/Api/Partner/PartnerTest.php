<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Partner;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Tests\Infrastructure\Double\Storage\InMemoryPartnerImageStorage;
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

    /** UUID v7 : bien formé, mais aucun identifiant de la pile n'est de cette version. */
    private const string UUID_V7 = '01890a5d-ac96-774b-bcce-b302099a8057';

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

    public function testColPartner(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, [], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION,
        ]);
    }

    /**
     * @param array<string, mixed> $query
     * @param list<int>            $expected numéros des partenaires attendus, dans l'ordre
     */
    #[DataProvider('provideLists')]
    public function testColPartnerReturnsExactlyTheRequestedPage(?string $user, array $query, array $expected, int $total, int $pages): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => $query] + $this->as($user));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        self::assertSame(
            array_map(static fn (int $index): string => 'Partner ' . $index, $expected),
            array_column($response->toArray(), 'title'),
        );
        self::assertSame((string) $total, $response->getHeaders()['x-total-count'][0]);
        self::assertSame((string) $pages, $response->getHeaders()['x-total-pages'][0]);
    }

    public static function provideLists(): Generator
    {
        $visible = [3, 2, 1];
        $all = [5, 4, 3, 2, 1];

        // Le nombre de pages ne trahit pas non plus les partenaires en attente.
        yield 'Last page of a visitor' => [null, ['page' => 2, 'itemsPerPage' => 2], [1], 3, 2];
        yield 'Last page of the owner' => [self::OWNER, ['page' => 2, 'itemsPerPage' => 2], [2, 1], 4, 2];
        yield 'Middle page of an administrator' => ['user_admin', ['page' => 2, 'itemsPerPage' => 2], [3, 2], 5, 3];
        yield 'Page after the last one' => [null, ['page' => 99], [], 3, 1];

        yield 'Moderator asking for pending ones' => ['user_moder', ['published' => 'false'], [], 0, 0];
        yield 'Another member asking for pending ones' => ['user_member_1', ['published' => 'false'], [], 0, 0];
        yield 'Owner asking for published ones' => [self::OWNER, ['published' => 'true'], $visible, 3, 1];
        yield 'Unreadable publication' => ['user_admin', ['published' => 'maybe'], $all, 5, 1];
        yield 'Empty publication' => ['user_admin', ['published' => ''], $all, 5, 1];
        yield 'Empty publication, as a visitor' => [null, ['published' => ''], $visible, 3, 1];

        // Le premier champ trie, le suivant départage : les publiés d'abord, puis par titre décroissant.
        yield 'Sort on two fields' => ['user_admin', ['order' => ['published' => 'desc', 'title' => 'desc']], [3, 2, 1, 5, 4], 5, 1];
        yield 'The same two fields the other way round' => ['user_admin', ['order' => ['title' => 'desc', 'published' => 'desc']], $all, 5, 1];

        // Un tri illisible est ignoré, jamais refusé : l'ordre par défaut répond.
        yield 'Field that cannot be sorted' => [null, ['order' => ['url' => 'asc']], $visible, 3, 1];
        yield 'Unknown sort direction' => [null, ['order' => ['title' => 'sideways']], $visible, 3, 1];

        yield 'Search in the url' => [null, ['q' => 'partner-2.example'], [2], 1, 1];
        yield 'Search in the English description' => [null, ['q' => 'DESCRIPTION 1'], [1], 1, 1];
        yield 'Search without any result' => [null, ['q' => 'absent'], [], 0, 0];
        yield 'Search for a percent sign' => [null, ['q' => '%'], [], 0, 0];
    }

    public function testColPartnerSortsPendingOnesFirstForTheAdministrator(): void
    {
        $partners = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => ['published' => 'asc']]], 'user_admin');

        self::assertSame([false, false, true, true, true], array_column($partners, 'published'));
    }

    /**
     * Le pseudo du propriétaire ne se montre qu'à l'administrateur : le chercher le trahirait aux
     * autres, propriétaire compris.
     */
    public function testColPartnerIsSearchedByOwnerForTheAdministratorOnly(): void
    {
        $members = self::getContainer()->get(MemberRepositoryInterface::class);
        $transactional = self::getContainer()->get(TransactionalInterface::class);
        self::assertInstanceOf(MemberRepositoryInterface::class, $members);
        self::assertInstanceOf(TransactionalInterface::class, $transactional);
        $transactional->transactional(function () use ($members): void {
            $at = new DateTimeImmutable('2026-01-01 10:00:00');
            $members->add(Member::provision(UserAccountId::fromString($this->userIdOf(self::OWNER)), MemberUsername::fromString('zebulon'), $at, $at));
        });

        $titles = fn (?string $user): array => array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => 'ZEBU']], $user), 'title');

        self::assertSame(['Partner 4', 'Partner 3', 'Partner 2', 'Partner 1'], $titles('user_admin'));
        self::assertSame([], $titles(null));
        self::assertSame([], $titles('user_moder'));
        self::assertSame([], $titles(self::OWNER));
    }

    /**
     * Les partenaires de test se rangent de la même façon par clics, titre ou création : l'ancre est
     * renommée et visitée pour que chaque tri donne un ordre qui lui est propre.
     *
     * @param array<string, string> $order
     * @param list<string>          $expected
     */
    #[DataProvider('provideSorts')]
    public function testColPartnerSortsOnTheRequestedField(array $order, array $expected): void
    {
        $this->patch(['title' => 'A renamed partner']);

        $partners = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => $order]]);

        self::assertSame($expected, array_column($partners, 'title'));
    }

    public static function provideSorts(): Generator
    {
        yield 'Title' => [['title' => 'asc'], ['A renamed partner', 'Partner 1', 'Partner 2']];
        yield 'Creation' => [['createdAt' => 'asc'], ['Partner 1', 'Partner 2', 'A renamed partner']];
        yield 'Clicks' => [['nbClic' => 'asc'], ['Partner 1', 'Partner 2', 'A renamed partner']];
        yield 'Clicks by default, most clicked first' => [[], ['A renamed partner', 'Partner 2', 'Partner 1']];
    }

    public function testColPartnerSortsATitleWithoutItsAccents(): void
    {
        $this->patch(['title' => 'Éclair']);

        $partners = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => ['title' => 'asc']]]);

        self::assertSame(['Éclair', 'Partner 1', 'Partner 2'], array_column($partners, 'title'));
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

    /**
     * `published` ne se montre qu'à qui la réponse apprend quelque chose, `userAccountId` et
     * `translations` à l'administrateur seul.
     *
     * @param list<string> $expected champs réservés que ce lecteur reçoit
     */
    #[DataProvider('provideReservedFields')]
    public function testGetPublishedPartnerShowsEachReaderItsFields(?string $username, array $expected): void
    {
        $partner = $this->ok(Request::METHOD_GET, self::ITEM, [], $username);

        self::assertSame($expected, array_values(array_intersect(['published', 'userAccountId', 'translations'], array_keys($partner))));
    }

    public static function provideReservedFields(): Generator
    {
        yield 'Visitor' => [null, []];
        yield 'Another member' => ['user_member_1', []];
        yield 'Moderator' => ['user_moder', []];
        yield 'Owner' => [self::OWNER, ['published']];
        yield 'Administrator' => ['user_admin', ['published', 'userAccountId', 'translations']];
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

    public function testPostPartnerAsAModeratorIsPendingAndOwnedByHim(): void
    {
        $partner = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => self::PAYLOAD], 'user_moder', Response::HTTP_CREATED);

        self::assertFalse($partner['published']);
        self::assertSame($this->userIdOf('user_moder'), $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . $partner['id'], [], 'user_admin')['userAccountId']);
    }

    /**
     * La casse d'un identifiant n'a pas de sens : écrit en majuscules, il désigne le même membre.
     */
    public function testPostPartnerRecognisesItsOwnerWhateverTheCase(): void
    {
        $partner = $this->ok(Request::METHOD_POST, self::URL_API_OPE, [
            'json' => ['userAccountId' => strtoupper($this->userIdOf('user_member_1'))] + self::PAYLOAD,
        ], 'user_admin', Response::HTTP_CREATED);

        self::assertSame('Café Crème', $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . $partner['id'], [], 'user_member_1')['title']);
    }

    /**
     * @param array<string, mixed> $changes
     * @param array<string, mixed> $expected
     */
    #[DataProvider('provideAcceptedPosts')]
    public function testPostPartnerAccepts(array $changes, array $expected): void
    {
        $posted = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => $changes + self::PAYLOAD], self::OWNER, Response::HTTP_CREATED);
        self::assertSame($posted['createdAt'], $posted['updatedAt']);

        $read = $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . $posted['id'], [], 'user_admin');
        self::assertSame($expected, array_intersect_key($read, $expected));
    }

    public static function provideAcceptedPosts(): Generator
    {
        yield 'Spaces around the texts' => [
            ['title' => '  Partner 9  ', 'description' => ['en' => ' A shop. ']],
            ['title' => 'Partner 9', 'slug' => 'partner-9', 'description' => 'A shop.'],
        ];
        yield 'English only' => [
            ['description' => ['en' => 'A shop.']],
            ['translations' => ['description' => ['en' => 'A shop.']]],
        ];
        yield 'Shortest texts' => [['title' => 'Al', 'description' => ['en' => 'Ok']], ['title' => 'Al', 'description' => 'Ok']];
        // Deux octets par caractère : les bornes comptent des caractères, en base aussi.
        yield 'Longest texts, with accents' => [
            ['title' => str_repeat('é', 100), 'description' => ['en' => str_repeat('é', 1000)]],
            ['title' => str_repeat('é', 100), 'description' => str_repeat('é', 1000)],
        ];
        $url = 'https://www.example.com/' . str_repeat('a', 76);
        yield 'Longest url' => [['url' => $url], ['url' => $url]];
        // Les espaces autour sont retirés : ils ne comptent pas dans la longueur.
        $spaced = static fn (int $length): string => ' ' . str_repeat('é', $length) . "\n";
        yield 'Longest texts, with spaces around' => [
            ['title' => $spaced(100), 'url' => " {$url} ", 'description' => ['en' => $spaced(1000), 'fr' => $spaced(1000)]],
            ['title' => str_repeat('é', 100), 'url' => $url, 'translations' => ['description' => ['en' => str_repeat('é', 1000), 'fr' => str_repeat('é', 1000)]]],
        ];
        // Tenus par le serveur : le client ne les choisit pas.
        yield 'Clicks and slug of the client' => [['nbClic' => 999, 'slug' => 'mine'], ['slug' => 'cafe-creme', 'nbClic' => 0]];
    }

    /**
     * Le titre d'un partenaire en attente est pris lui aussi, et un refus n'écrit rien.
     */
    public function testRefusedPostWritesNothing(): void
    {
        $this->fails(Request::METHOD_POST, self::URL_API_OPE, Response::HTTP_CONFLICT, [
            'json' => ['title' => PartnerTestDataSeeder::PENDING_TITLE] + self::PAYLOAD,
        ], 'user_member_1');

        self::assertCount(PartnerTestDataSeeder::COUNT, $this->ok(Request::METHOD_GET, self::URL_API_OPE, [], 'user_admin'));
    }

    /**
     * La première refusée par la validation HTTP, la seconde par le Domain : deux chemins de traduction.
     *
     * @param array<string, mixed> $changes
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testPostPartnerIsRefusedInTheLanguageOfTheRequest(array $changes, int $code, string $detail): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, [
            'headers' => ['Accept-Language' => 'fr-FR,fr;q=0.9'],
            'json' => $changes + self::PAYLOAD,
        ] + $this->as(self::OWNER));
        self::assertNotNull($response);

        self::assertSame($code, $response->getStatusCode());
        self::assertSame($detail, $response->toArray(false)['detail']);
    }

    public static function provideFrenchRefusals(): Generator
    {
        yield 'Validation' => [['title' => 'R'], Response::HTTP_UNPROCESSABLE_ENTITY, 'title: Le titre doit contenir au moins 2 caractères.'];
        yield 'Domain' => [['title' => PartnerTestDataSeeder::ANCHOR_TITLE], Response::HTTP_CONFLICT, 'Un partenaire porte déjà ce titre.'];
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
        yield 'Empty owner' => [$admin + ['json' => ['userAccountId' => ''] + self::PAYLOAD], $invalid, 'userAccountId: This value should not be blank.'];
        yield 'Owner of an unused UUID version' => [$admin + ['json' => ['userAccountId' => self::UUID_V7] + self::PAYLOAD], $invalid, 'userAccountId: This value is not a valid UUID.'];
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
        foreach (['title', 'url', 'description'] as $field) {
            yield 'No ' . $field => [$member + ['json' => array_diff_key(self::PAYLOAD, [$field => true])], $invalid, $field . ': This value should not be blank.'];
        }

        $refused = [
            'Title too long' => [['title' => str_repeat('a', 101)], 'title: The title must be at most 100 characters long.'],
            'Blank title' => [['title' => '     '], 'title: This value should not be blank.'],
            'Title without a letter or a digit' => [['title' => '!!!'], 'The title or name must contain at least one letter or digit.'],
            // Un membre propose le lien, qui s'affiche sur le site : un `javascript:` s'y exécuterait au clic.
            'Script as url' => [['url' => 'javascript:alert(1)'], 'url: This value is not a valid URL.'],
            'Url that is not http' => [['url' => 'ftp://www.example.com'], 'url: This value is not a valid URL.'],
            'Url of the local host' => [['url' => 'http://localhost/abc'], 'url: This URL is missing a top-level domain.'],
            'Url of an IP address' => [['url' => 'http://192.168.0.1/a'], 'url: This URL is missing a top-level domain.'],
            'Description too short' => [['description' => ['en' => 'A']], 'description[en]: This value is too short.'],
            'Description too long' => [['description' => ['en' => str_repeat('a', 1001)]], 'description[en]: This value is too long.'],
            'Blank description' => [['description' => ['en' => '     ']], 'description[en]: This value should not be blank.'],
            'Null French description' => [['description' => ['en' => 'A shop.', 'fr' => null]], 'description[fr]: This value should not be blank.'],
            'Description is a list' => [['description' => ['A shop.']], 'description[en]: This field is missing.'],
        ];
        foreach ($refused as $name => [$changes, $message]) {
            yield $name => [$member + ['json' => $changes + self::PAYLOAD], $invalid, $message];
        }

        // Deux titres que seules la casse ou la ponctuation distinguent donneraient le même slug.
        yield 'Title with the slug of another partner' => [$member + ['json' => ['title' => 'PARTNER 3 !'] + self::PAYLOAD], Response::HTTP_CONFLICT, 'A partner already has this title.'];
        yield 'Owner is a number' => [$admin + ['json' => ['userAccountId' => 12] + self::PAYLOAD], Response::HTTP_BAD_REQUEST, null];
        yield 'Malformed JSON' => [$member + ['headers' => ['Content-Type' => 'application/json'], 'body' => '{"title":'], Response::HTTP_BAD_REQUEST, null];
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

    /**
     * Un partenaire resté sans propriétaire n'est à personne tant qu'un administrateur ne l'a pas confié.
     */
    public function testPatchPartnerGivesAnOwnerToAnOrphan(): void
    {
        $orphan = $this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => PartnerTestDataSeeder::ORPHAN_TITLE]], 'user_admin')[0];
        self::assertArrayNotHasKey('userAccountId', $orphan);
        $item = self::URL_API_OPE . '/' . $orphan['id'];

        $this->patch(['userAccountId' => $this->userIdOf('user_member_1')], $item);

        self::assertSame(PartnerTestDataSeeder::ORPHAN_TITLE, $this->ok(Request::METHOD_GET, $item, [], 'user_member_1')['title']);
    }

    /**
     * L'ancien propriétaire perd aussi le droit d'illustrer, le nouveau le gagne.
     */
    public function testHandedOverPartnerIsIllustratedByItsNewOwnerOnly(): void
    {
        $this->patch(['userAccountId' => $this->userIdOf('user_member_1')], self::PENDING_ITEM);

        $this->fails(Request::METHOD_POST, self::PENDING_ITEM . '/image', Response::HTTP_NOT_FOUND, $this->imageUpload(self::png()), self::OWNER);
        $this->ok(Request::METHOD_POST, self::PENDING_ITEM . '/image', $this->imageUpload(self::png()), 'user_member_1');
    }

    /**
     * Retiré de la publication, il redevient une proposition : ses visiteurs le perdent, son
     * propriétaire le voit et peut de nouveau l'illustrer.
     */
    public function testUnpublishedPartnerGoesBackToItsOwner(): void
    {
        $this->patch(['published' => false]);

        $this->fails(Request::METHOD_GET, self::ITEM, Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_GET, self::ITEM, Response::HTTP_NOT_FOUND, [], 'user_member_1');
        self::assertFalse($this->ok(Request::METHOD_GET, self::ITEM, [], self::OWNER)['published']);
        $this->ok(Request::METHOD_POST, self::ITEM . '/image', $this->imageUpload(self::png()), self::OWNER);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $expected ce que la correction change dans la réponse
     */
    #[DataProvider('provideRevisions')]
    public function testPatchPartnerChangesOnlyWhatItSends(array $payload, array $expected): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ITEM, [], 'user_admin');
        $patched = $this->patch($payload);

        self::assertGreaterThan(new DateTimeImmutable($this->anchorDate()), new DateTimeImmutable($patched['updatedAt']));
        self::assertEquals(['updatedAt' => $patched['updatedAt']] + $expected + $before, $patched);
        self::assertSame($patched, $this->ok(Request::METHOD_GET, self::ITEM, [], 'user_admin'));
    }

    public static function provideRevisions(): Generator
    {
        yield 'Url' => [['url' => 'https://www.example.com'], ['url' => 'https://www.example.com']];
        yield 'Url with accents, and spaces around' => [['url' => ' https://www.exämple.com/été '], ['url' => 'https://www.exämple.com/été']];
        $url = 'https://www.example.com/' . str_repeat('a', 76);
        $text = str_repeat('b', 1000);
        yield 'Longest texts, with spaces around' => [
            ['title' => ' ' . str_repeat('b', 100) . ' ', 'url' => " {$url} ", 'description' => ['en' => " {$text}\n", 'fr' => " {$text}\n"]],
            ['title' => str_repeat('b', 100), 'slug' => str_repeat('b', 100), 'url' => $url, 'description' => $text, 'translations' => ['description' => ['en' => $text, 'fr' => $text]]],
        ];
        yield 'Owner' => [['userAccountId' => self::NAMED_OWNER], ['userAccountId' => self::NAMED_OWNER]];
        yield 'Case of the title, same slug' => [['title' => 'PARTNER 3'], ['title' => 'PARTNER 3']];
        // Un champ traduit est remplacé en entier : la langue omise disparaît.
        yield 'French description left out' => [
            ['description' => ['en' => 'A shop.']],
            ['description' => 'A shop.', 'translations' => ['description' => ['en' => 'A shop.']]],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRevisionsWithoutChange')]
    public function testPatchPartnerWithoutChangeKeepsTheUpdateDate(array $payload): void
    {
        $before = $this->ok(Request::METHOD_GET, self::ITEM, [], 'user_admin');

        self::assertSame($this->anchorDate(), $before['updatedAt']);
        self::assertSame($before, $this->patch($payload));
    }

    public static function provideRevisionsWithoutChange(): Generator
    {
        yield 'Same title' => [['title' => PartnerTestDataSeeder::ANCHOR_TITLE]];
        yield 'Already published' => [['published' => true]];
        yield 'Same description, languages in another order' => [['description' => ['fr' => 'Présentation 3', 'en' => 'Description 3']]];
        // `null` vaut un champ absent : il ne vide rien, et ne retire pas le propriétaire.
        yield 'Null fields' => [['title' => null, 'url' => null, 'description' => null, 'published' => null, 'userAccountId' => null]];
        yield 'Clicks and slug of the client' => [['nbClic' => 1, 'slug' => 'mine']];
    }

    public function testRefusedPatchChangesNothing(): void
    {
        $before = $this->ok(Request::METHOD_GET, self::PENDING_ITEM, [], 'user_admin');

        $this->fails(Request::METHOD_PATCH, self::PENDING_ITEM, Response::HTTP_CONFLICT, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['title' => 'New title', 'userAccountId' => self::NAMED_OWNER, 'published' => true],
        ], 'user_admin', 'A partner cannot be published without an image.');

        self::assertSame($before, $this->ok(Request::METHOD_GET, self::PENDING_ITEM, [], 'user_admin'));
    }

    public static function providePatchPartnerException(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;

        yield 'Empty title' => [['title' => ''], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Blank title' => [['title' => '     '], $invalid, 'title: The title must be at least 2 characters long.'];
        yield 'Script as url' => [['url' => 'javascript:alert(1)'], $invalid, 'url: This value is not a valid URL.'];
        yield 'Empty url' => [['url' => ''], $invalid, 'url: The url must be at least 10 characters long.'];
        yield 'French description only' => [['description' => ['fr' => 'Un café.']], $invalid, 'description[en]: This field is missing.'];
        yield 'Unsupported language' => [['description' => ['en' => 'A shop.', 'de' => 'Ein Café.']], $invalid, 'description[de]: This field was not expected.'];
        yield 'Empty owner' => [['userAccountId' => ''], $invalid, 'userAccountId: This value should not be blank.'];
        yield 'Owner of an unused UUID version' => [['userAccountId' => self::UUID_V7], $invalid, 'userAccountId: This value is not a valid UUID.'];
        yield 'Publication is not a boolean' => [['published' => 'yes'], Response::HTTP_BAD_REQUEST, 'The input data is misformatted.'];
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

    public function testDeletedPartnerIsGoneEverywhere(): void
    {
        $this->ok(Request::METHOD_DELETE, self::ITEM, [], 'user_admin', Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_DELETE, self::ITEM, Response::HTTP_NOT_FOUND, [], 'user_admin');
        self::assertSame(['Partner 2', 'Partner 1'], array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE), 'title'));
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
        yield 'Unknown' => [self::UNKNOWN_ITEM, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN']], Response::HTTP_NOT_FOUND, 'Partner not found.'];
        yield 'Published, as another member' => [self::ITEM, ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER_1']], Response::HTTP_FORBIDDEN, 'Only the administrator can change the image of a published partner.'];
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

    /**
     * Le nom et le type annoncés par le client ne comptent pas : le contenu décide de l'extension.
     */
    public function testPostImageTrustsTheContentAndNotTheClient(): void
    {
        $partner = $this->ok(Request::METHOD_POST, self::PENDING_ITEM . '/image', $this->imageUpload(self::png(), 'shell.php', 'image/jpeg'), self::OWNER);

        self::assertMatchesRegularExpression('#/[a-z0-9]{32}\.png$#', $partner['imageUrl']);
    }

    public function testPostImageAcceptsTheLargestDimensions(): void
    {
        $this->ok(Request::METHOD_POST, self::PENDING_ITEM . '/image', $this->imageUpload(self::png(1280, 960)), self::OWNER);
    }

    #[DataProvider('provideRefusedImages')]
    public function testRefusedImageKeepsThePreviousOne(string $contents, string $message): void
    {
        $this->fails(Request::METHOD_POST, self::ITEM . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, $this->imageUpload($contents), 'user_admin', $message);

        self::assertStringEndsWith(PartnerTestDataSeeder::ANCHOR_IMAGE, $this->ok(Request::METHOD_GET, self::ITEM)['imageUrl']);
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
        $this->fails(Request::METHOD_POST, self::PENDING_ITEM . '/image', Response::HTTP_UNPROCESSABLE_ENTITY, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
        ], self::OWNER, 'imageFile: Please upload an image.');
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

    /**
     * Chaque appel compte un clic et un seul, quoi que dise le corps, et ne passe pas pour une
     * correction du partenaire.
     */
    public function testIncrementIgnoresItsBodyAndKeepsTheUpdateDate(): void
    {
        foreach (['{"nbClic":500}', '{'] as $body) {
            $this->ok(Request::METHOD_PATCH, self::ITEM . '/increment', [
                'headers' => ['Content-Type' => self::MERGE_PATCH],
                'body' => $body,
            ], null, Response::HTTP_NO_CONTENT);
        }

        $partner = $this->ok(Request::METHOD_GET, self::ITEM);
        self::assertSame(PartnerTestDataSeeder::ANCHOR_CLICKS + 2, $partner['nbClic']);
        self::assertSame($this->anchorDate(), $partner['updatedAt']);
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
        yield 'Increment pending as its owner' => [Request::METHOD_PATCH, self::PENDING_ITEM . '/increment', ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'], ...$increment]];
        yield 'Increment pending' => [Request::METHOD_PATCH, self::PENDING_ITEM . '/increment', $increment];
        yield 'Get invalid id' => [Request::METHOD_GET, self::INVALID_ITEM, []];
        yield 'Delete invalid id' => [Request::METHOD_DELETE, self::INVALID_ITEM, $admin];
    }

    #[DataProvider('provideNotFound')]
    public function testNotFound(string $method, string $uri, array $options): void
    {
        $this->assertNotFound($method, $uri, $options);
    }

    /**
     * Deux envois simultanés remplaceraient sinon la même image : l'un des deux nouveaux fichiers resterait
     * stocké pour toujours, comme celui envoyé pendant la suppression.
     */
    #[TestWith([Request::METHOD_POST])]
    #[TestWith([Request::METHOD_DELETE])]
    public function testAPartnerIsLockedWhileItsFileChanges(string $method): void
    {
        self::assertFalse($this->hasLockedARowOf('partner'));

        if (Request::METHOD_POST === $method) {
            $this->ok($method, self::ITEM . '/image', $this->imageUpload(self::png()), 'user_admin');
        } else {
            $this->ok($method, self::ITEM, [], 'user_admin', Response::HTTP_NO_CONTENT);
        }

        self::assertTrue($this->hasLockedARowOf('partner'));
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
    private function imageUpload(string $contents, string $name = 'partner.png', string $mimeType = 'image/png'): array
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
        return (new DateTimeImmutable(PartnerTestDataSeeder::ANCHOR_DATE))->format(DateTimeInterface::ATOM);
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
        ], 'user_admin');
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
