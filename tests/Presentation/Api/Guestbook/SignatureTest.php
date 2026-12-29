<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Guestbook;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use DateTimeInterface;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

/**
 * Contrat de `/api/signatures` de l'API en_develop_v2, repris à l'URL près.
 */
final class SignatureTest extends BaseTest
{
    protected const string URL_API_OPE = self::URL_API . 'community/signatures';

    private const string ITEM = self::URL_API_OPE . '/' . SignatureTestDataSeeder::ANCHOR_ID;

    private const string UNKNOWN_ITEM = self::URL_API_OPE . '/550e8400-e29b-41d4-a716-446655440099';

    private const string INVALID_ITEM = self::URL_API_OPE . '/invalid-uuid';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array VALID_POST = ['auteur' => 'Eddy', 'message' => 'Bravo pour le site'];

    private const array COLLECTION_SERIALIZATION = [
        'hasKey' => ['id', 'auteur', 'message', 'createdAt'],
        'hasNotKey' => ['updatedAt'],
    ];

    private const array ITEM_SERIALIZATION = [
        'hasKey' => ['id', 'auteur', 'message', 'createdAt', 'updatedAt'],
    ];

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $signatures = $container->get(SignatureRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$signatures instanceof SignatureRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Guestbook test data services not found.');
        }

        (new SignatureTestDataSeeder($signatures, $transactional))->seed();
        $this->getManager()->clear();
    }

    public function testColSignature(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, [], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION,
        ]);
    }

    /**
     * @param list<int> $expected numéros des signatures attendues, dans l'ordre
     */
    #[DataProvider('provideLists')]
    public function testColSignatureReturnsExactlyTheRequestedPage(array $query, array $expected, int $total, int $pages): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => $query]);
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        self::assertSame(
            array_map(static fn (int $index): string => 'auteur ' . $index, $expected),
            array_column($response->toArray(), 'auteur'),
        );
        self::assertSame((string) $total, $response->getHeaders()['x-total-count'][0]);
        self::assertSame((string) $pages, $response->getHeaders()['x-total-pages'][0]);
    }

    public static function provideLists(): Generator
    {
        $all = [7, 6, 5, 4, 3, 2, 1];

        yield 'Middle page' => [['page' => 2, 'itemsPerPage' => 3], [4, 3, 2], 7, 3];
        yield 'Last page, incomplete' => [['page' => 3, 'itemsPerPage' => 3], [1], 7, 3];
        yield 'Page after the last one' => [['page' => 99], [], 7, 1];
        yield 'Largest page a request can name' => [['page' => PHP_INT_MAX], [], 7, 1];
        yield 'Oldest first, second page' => [
            ['order' => ['createdAt' => 'asc'], 'page' => 2, 'itemsPerPage' => 3], [4, 5, 6], 7, 3,
        ];

        // Un paramètre illisible est ignoré, jamais refusé : la liste par défaut répond.
        yield 'Page zero' => [['page' => 0], $all, 7, 1];
        yield 'Negative page' => [['page' => -1], $all, 7, 1];
        yield 'Page is not a number' => [['page' => 'abc'], $all, 7, 1];
        yield 'Zero items per page' => [['itemsPerPage' => 0], $all, 7, 1];
        yield 'Items per page is not a number' => [['itemsPerPage' => 'abc'], $all, 7, 1];
        yield 'Unknown sort direction' => [['order' => ['createdAt' => 'sideways']], $all, 7, 1];
        yield 'Field that cannot be sorted' => [['order' => ['auteur' => 'asc']], $all, 7, 1];
        yield 'Order is not a list of fields' => [['order' => 'createdAt'], $all, 7, 1];
        yield 'Search is not a string' => [['q' => ['auteur 7']], $all, 7, 1];

        yield 'Search is not readable text' => [['q' => "\xFF"], $all, 7, 1];

        yield 'Empty search' => [['q' => ''], $all, 7, 1];
        yield 'Blank search' => [['q' => '   '], $all, 7, 1];
        yield 'Search around spaces' => [['q' => '  auteur 7  '], [7], 1, 1];
        yield 'Search with accents the text does not have' => [['q' => 'AUTÉUR 7'], [7], 1, 1];
        yield 'Search without any result' => [['q' => 'absent'], [], 0, 0];
        // Jokers de LIKE : cherchés tels quels, sinon ils ramèneraient tout le livre d'or.
        yield 'Search for a percent sign' => [['q' => '%'], [], 0, 0];
        yield 'Search for an underscore' => [['q' => '_'], [], 0, 0];
        yield 'Search, sort and pagination together' => [
            ['q' => 'signature', 'order' => ['createdAt' => 'asc'], 'page' => 2, 'itemsPerPage' => 2], [3, 4], 7, 4,
        ];
    }

    public function testColSignatureListsTheNewestFirstAndExposesPaginationHeaders(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'query' => ['itemsPerPage' => 2],
        ]);
        self::assertNotNull($response);

        $items = $response->toArray();
        $headers = $response->getHeaders();

        self::assertCount(2, $items);
        self::assertSame(SignatureTestDataSeeder::NEWEST_AUTHOR, $items[0]['auteur']);
        self::assertSame((string) SignatureTestDataSeeder::COUNT, $headers['x-total-count'][0]);
        self::assertSame('4', $headers['x-total-pages'][0]);
    }

    public function testColSignatureCanListTheOldestFirst(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'query' => ['order' => ['createdAt' => 'asc']],
        ]);
        self::assertNotNull($response);

        self::assertSame(SignatureTestDataSeeder::ANCHOR_AUTHOR, $response->toArray()[0]['auteur']);
    }

    #[DataProvider('provideSearches')]
    public function testColSignatureSearchesTheAuthorAndTheMessage(string $search): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['q' => $search]]);
        self::assertNotNull($response);

        self::assertSame([SignatureTestDataSeeder::NEWEST_AUTHOR], array_column($response->toArray(), 'auteur'));
        self::assertSame('1', $response->getHeaders()['x-total-count'][0]);
    }

    public static function provideSearches(): Generator
    {
        yield 'Author' => [strtoupper(SignatureTestDataSeeder::NEWEST_AUTHOR)];
        yield 'Message' => ['signature 7'];
    }

    public function testGetSignature(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::ITEM, [], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'id' => SignatureTestDataSeeder::ANCHOR_ID,
                'auteur' => SignatureTestDataSeeder::ANCHOR_AUTHOR,
                'message' => SignatureTestDataSeeder::ANCHOR_MESSAGE,
                'createdAt' => $this->anchorDate(),
                'updatedAt' => $this->anchorDate(),
            ],
        ]);
    }

    /**
     * Signer ne demande aucun compte.
     */
    public function testPostSignatureWithoutAccount(): void
    {
        $this->testSuccess(Request::METHOD_POST, self::URL_API_OPE, [
            'json' => ['auteur' => '  Eddy  ', 'message' => 'Bravo pour le site'],
        ], Response::HTTP_CREATED, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['auteur' => 'Eddy', 'message' => 'Bravo pour le site'],
        ]);
    }

    public function testPostedSignatureOpensTheListAndIsReadAtItsLocation(): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, ['json' => self::VALID_POST]);
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());

        $posted = $response->toArray();
        $location = $response->getHeaders()['location'][0];

        self::assertSame(self::URL_API_OPE . '/' . $posted['id'], $location);
        self::assertSame($posted['createdAt'], $posted['updatedAt']);
        self::assertSame($posted, $this->ok(Request::METHOD_GET, $location));

        $list = $this->ok(Request::METHOD_GET, self::URL_API_OPE);
        self::assertCount(SignatureTestDataSeeder::COUNT + 1, $list);
        self::assertSame($posted['id'], $list[0]['id']);
    }

    public function testPostSignatureWithAnAccount(): void
    {
        $signature = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => self::VALID_POST], $this->userMember, Response::HTTP_CREATED);

        self::assertSame('Eddy', $signature['auteur']);
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('provideAcceptedPosts')]
    public function testPostSignatureKeepsTheTextAsWritten(array $payload, string $author, string $message): void
    {
        $posted = $this->ok(Request::METHOD_POST, self::URL_API_OPE, ['json' => $payload], code: Response::HTTP_CREATED);
        $read = $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . $posted['id']);

        self::assertSame($author, $read['auteur']);
        self::assertSame($message, $read['message']);
    }

    public static function provideAcceptedPosts(): Generator
    {
        yield 'Shortest texts' => [['auteur' => 'Al', 'message' => 'Cool'], 'Al', 'Cool'];
        // Deux octets par caractère : les bornes comptent des caractères, en base aussi.
        $author = str_repeat('é', 40);
        $message = str_repeat('é', 500);
        yield 'Longest texts, with accents' => [['auteur' => $author, 'message' => $message], $author, $message];
        // Les espaces autour sont retirés : ils ne comptent pas dans la longueur.
        yield 'Longest texts, with spaces around' => [['auteur' => " {$author} ", 'message' => " {$message}\n"], $author, $message];
        yield 'Spaces around, line break inside' => [
            ['auteur' => 'Eddy', 'message' => "  Bravo\npour le site  "], 'Eddy', "Bravo\npour le site",
        ];
        // L'API rend le texte brut : l'échapper est le travail du front.
        yield 'HTML and emoji' => [['auteur' => 'Eddy', 'message' => '<b>Bravo</b> 🎉'], 'Eddy', '<b>Bravo</b> 🎉'];
    }

    public function testPostSignatureIgnoresTheDatesOfTheClient(): void
    {
        $posted = $this->ok(Request::METHOD_POST, self::URL_API_OPE, [
            'json' => ['createdAt' => '2001-01-01T00:00:00+00:00', 'updatedAt' => '2001-01-01T00:00:00+00:00', ...self::VALID_POST],
        ], code: Response::HTTP_CREATED);

        self::assertGreaterThan(new DateTimeImmutable('-1 hour'), new DateTimeImmutable($posted['createdAt']));
        self::assertGreaterThan(new DateTimeImmutable('-1 hour'), new DateTimeImmutable($posted['updatedAt']));
    }

    public function testPostSignatureReportsEveryInvalidField(): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, ['json' => ['auteur' => 'E', 'message' => 'abc']]);
        self::assertNotNull($response);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame(['auteur', 'message'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    /**
     * La première refusée par la validation HTTP, la seconde par le Domain : deux chemins de traduction.
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testPostSignatureIsRefusedInTheLanguageOfTheRequest(string $author, string $detail): void
    {
        $response = $this->request(Request::METHOD_POST, self::URL_API_OPE, [
            'headers' => ['Accept-Language' => 'fr-FR,fr;q=0.9'],
            'json' => ['auteur' => $author] + self::VALID_POST,
        ]);
        self::assertNotNull($response);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame($detail, $response->toArray(false)['detail']);
    }

    public static function provideFrenchRefusals(): Generator
    {
        yield 'Validation' => ['E', "auteur: L'auteur doit contenir au moins 2 caractères."];
        yield 'Domain' => ["Ed\0dy", 'Un texte ne peut pas contenir de caractères de contrôle.'];
    }

    #[DataProvider('provideRefusedPosts')]
    public function testRefusedPostWritesNothing(array $payload, int $code): void
    {
        $this->fails(Request::METHOD_POST, self::URL_API_OPE, $code, ['json' => $payload]);

        self::assertCount(SignatureTestDataSeeder::COUNT, $this->ok(Request::METHOD_GET, self::URL_API_OPE));
    }

    public static function provideRefusedPosts(): Generator
    {
        yield 'By the validation' => [['auteur' => 'E'] + self::VALID_POST, Response::HTTP_UNPROCESSABLE_ENTITY];
        yield 'By the domain' => [['auteur' => '     '] + self::VALID_POST, Response::HTTP_UNPROCESSABLE_ENTITY];
        // PostgreSQL couperait ce texte au caractère nul : `E`, trop court pour être relu, et toute la
        // liste répondrait 422.
        yield 'With a null character' => [['auteur' => "E\0ddy"] + self::VALID_POST, Response::HTTP_UNPROCESSABLE_ENTITY];
        // L'identifiant vient du serveur : en fournir un ne remplace pas la signature qui le porte.
        yield 'With the id of another signature' => [
            ['id' => SignatureTestDataSeeder::ANCHOR_ID] + self::VALID_POST, Response::HTTP_BAD_REQUEST,
        ];
    }

    public static function providePostSignatureException(): Generator
    {
        yield 'Empty' => [
            ['json' => []],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: This value should not be blank.',
        ];
        yield 'Author too short' => [
            ['json' => ['auteur' => 'E', 'message' => 'Bravo pour le site']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: The author must be at least 2 characters long.',
        ];
        yield 'Author too long' => [
            ['json' => ['auteur' => str_repeat('a', 41), 'message' => 'Bravo pour le site']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: The author must be at most 40 characters long.',
        ];
        yield 'Message too short' => [
            ['json' => ['auteur' => 'Eddy', 'message' => 'abc']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at least 4 characters long.',
        ];
        yield 'Message too long' => [
            ['json' => ['auteur' => 'Eddy', 'message' => str_repeat('a', 501)]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at most 500 characters long.',
        ];
        yield 'Blank author' => [
            ['json' => ['auteur' => '     ', 'message' => 'Bravo pour le site']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: This value should not be blank.',
        ];
        yield 'Blank message' => [
            ['json' => ['auteur' => 'Eddy', 'message' => '      ']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: This value should not be blank.',
        ];
        yield 'Author too short without its spaces' => [
            ['json' => ['auteur' => 'E    ', 'message' => 'Bravo pour le site']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: The author must be at least 2 characters long.',
        ];
        yield 'Message too short without its spaces' => [
            ['json' => ['auteur' => 'Eddy', 'message' => ' abc ']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at least 4 characters long.',
        ];
        yield 'No author' => [
            ['json' => ['message' => 'Bravo pour le site']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: This value should not be blank.',
        ];
        yield 'No message' => [
            ['json' => ['auteur' => 'Eddy']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: This value should not be blank.',
        ];
        yield 'Author is not a string' => [
            ['json' => ['auteur' => ['Eddy'], 'message' => 'Bravo pour le site']],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
        yield 'Author is a number' => [
            ['json' => ['auteur' => 12, 'message' => 'Bravo pour le site']],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
        yield 'Author is null' => [
            ['json' => ['auteur' => null, 'message' => 'Bravo pour le site']],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
        yield 'Malformed JSON' => [
            ['headers' => ['Content-Type' => 'application/json'], 'body' => '{"auteur":'],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
        yield 'Not JSON' => [
            ['headers' => ['Content-Type' => 'application/x-www-form-urlencoded'], 'body' => 'auteur=Eddy&message=Bravo'],
            Response::HTTP_UNSUPPORTED_MEDIA_TYPE,
            null,
        ];
    }

    #[DataProvider('providePostSignatureException')]
    public function testPostSignatureException(array $options, int $code, ?string $message): void
    {
        $this->testException(Request::METHOD_POST, self::URL_API_OPE, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public static function providePatchSignatureSuccess(): Generator
    {
        yield 'Moderator' => [self::PLACEHOLDERS['TOKENS']['MODER']];
        yield 'Admin' => [self::PLACEHOLDERS['TOKENS']['ADMIN']];
    }

    #[DataProvider('providePatchSignatureSuccess')]
    public function testPatchSignatureSuccess(string $token): void
    {
        $this->testSuccess(Request::METHOD_PATCH, self::ITEM, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'json' => ['message' => 'Message corrigé par la modération'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'auteur' => SignatureTestDataSeeder::ANCHOR_AUTHOR,
                'message' => 'Message corrigé par la modération',
            ],
        ]);
    }

    /**
     * @param array<string, string> $payload
     */
    #[DataProvider('provideModerations')]
    public function testPatchSignatureChangesOnlyWhatItSends(array $payload, string $author, string $message): void
    {
        $patched = $this->patch($payload);

        self::assertSame($author, $patched['auteur']);
        self::assertSame($message, $patched['message']);
        self::assertSame($this->anchorDate(), $patched['createdAt']);
        self::assertGreaterThan(new DateTimeImmutable($this->anchorDate()), new DateTimeImmutable($patched['updatedAt']));
        self::assertSame($patched, $this->ok(Request::METHOD_GET, self::ITEM));
    }

    public static function provideModerations(): Generator
    {
        yield 'Author' => [['auteur' => '  Marie  '], 'Marie', SignatureTestDataSeeder::ANCHOR_MESSAGE];
        yield 'Message' => [['message' => 'Corrigé'], SignatureTestDataSeeder::ANCHOR_AUTHOR, 'Corrigé'];
        $author = str_repeat('é', 40);
        $message = str_repeat('é', 500);
        yield 'Longest texts, with spaces around' => [['auteur' => " {$author} ", 'message' => " {$message}\n"], $author, $message];
        yield 'Both' => [['auteur' => 'Marie', 'message' => 'Corrigé'], 'Marie', 'Corrigé'];
    }

    /**
     * @param array<string, string|null> $payload
     */
    #[DataProvider('provideModerationsWithoutChange')]
    public function testPatchSignatureWithoutChangeKeepsTheUpdateDate(array $payload): void
    {
        $patched = $this->patch($payload);

        self::assertSame(SignatureTestDataSeeder::ANCHOR_AUTHOR, $patched['auteur']);
        self::assertSame(SignatureTestDataSeeder::ANCHOR_MESSAGE, $patched['message']);
        self::assertSame($this->anchorDate(), $patched['updatedAt']);
    }

    public static function provideModerationsWithoutChange(): Generator
    {
        yield 'Same author' => [['auteur' => SignatureTestDataSeeder::ANCHOR_AUTHOR]];
        // `null` vaut un champ absent : il ne vide rien.
        yield 'Null fields' => [['auteur' => null, 'message' => null]];
        yield 'Dates of the client' => [['createdAt' => '2001-01-01T00:00:00+00:00', 'updatedAt' => '2001-01-01T00:00:00+00:00']];
    }

    public function testRefusedPatchChangesNothing(): void
    {
        $this->fails(Request::METHOD_PATCH, self::ITEM, Response::HTTP_UNPROCESSABLE_ENTITY, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['auteur' => 'Marie', 'message' => '      '],
        ], $this->userModer);

        self::assertSame(SignatureTestDataSeeder::ANCHOR_AUTHOR, $this->ok(Request::METHOD_GET, self::ITEM)['auteur']);
    }

    /**
     * Une correction partielle s'envoie en merge-patch : le JSON ordinaire est refusé, pas interprété.
     */
    public function testPatchSignatureOnlyAcceptsMergePatch(): void
    {
        $this->fails(Request::METHOD_PATCH, self::ITEM, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['auteur' => 'Marie'],
        ], $this->userModer);
    }

    public static function providePatchSignatureException(): Generator
    {
        $moder = ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER']];

        yield 'No token' => [[], Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN, null];
        yield 'Message too short' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER'], 'json' => ['message' => 'abc']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at least 4 characters long.',
        ];
        yield 'Message too long' => [
            $moder + ['json' => ['message' => str_repeat('a', 501)]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at most 500 characters long.',
        ];
        yield 'Empty message' => [
            $moder + ['json' => ['message' => '']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at least 4 characters long.',
        ];
        yield 'Author too short' => [
            $moder + ['json' => ['auteur' => 'E']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: The author must be at least 2 characters long.',
        ];
        yield 'Author too long' => [
            $moder + ['json' => ['auteur' => str_repeat('a', 41)]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: The author must be at most 40 characters long.',
        ];
        yield 'Blank author' => [
            $moder + ['json' => ['auteur' => '     ']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'auteur: The author must be at least 2 characters long.',
        ];
        yield 'Message is not a string' => [
            $moder + ['json' => ['message' => ['Corrigé']]],
            Response::HTTP_BAD_REQUEST,
            null,
        ];
        yield 'Null character' => [
            $moder + ['json' => ['message' => "Corrigé\0 par la modération"]],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'A text cannot contain control characters.',
        ];
        // Le droit se vérifie avant le corps : un anonyme n'apprend rien de la validation.
        yield 'No token and an invalid body' => [['json' => ['message' => 'abc']], Response::HTTP_UNAUTHORIZED, null];
    }

    #[DataProvider('providePatchSignatureException')]
    public function testPatchSignatureException(array $options, int $code, ?string $message): void
    {
        $options['headers'] = ['Content-Type' => 'application/merge-patch+json'];
        $options['json'] ??= ['message' => 'Message corrigé par la modération'];

        $this->testException(Request::METHOD_PATCH, self::ITEM, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => $message,
        ]);
    }

    public static function provideDeleteSignatureSuccess(): Generator
    {
        yield 'Moderator' => ['user_moder'];
        yield 'Admin' => ['user_admin'];
    }

    #[DataProvider('provideDeleteSignatureSuccess')]
    public function testDeletedSignatureIsGoneEverywhere(string $user): void
    {
        $this->ok(Request::METHOD_DELETE, self::ITEM, [], $user, Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_GET, self::ITEM, Response::HTTP_NOT_FOUND);
        $this->fails(Request::METHOD_DELETE, self::ITEM, Response::HTTP_NOT_FOUND, [], $user);

        $list = $this->ok(Request::METHOD_GET, self::URL_API_OPE);
        self::assertCount(SignatureTestDataSeeder::COUNT - 1, $list);
        self::assertNotContains(SignatureTestDataSeeder::ANCHOR_ID, array_column($list, 'id'));
    }

    public static function provideDeleteSignatureException(): Generator
    {
        yield 'No token' => [[], Response::HTTP_UNAUTHORIZED];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN];
    }

    public function testRefusedDeleteKeepsTheSignature(): void
    {
        $this->fails(Request::METHOD_DELETE, self::ITEM, Response::HTTP_FORBIDDEN, [], $this->userMember);

        self::assertSame(SignatureTestDataSeeder::ANCHOR_ID, $this->ok(Request::METHOD_GET, self::ITEM)['id']);
    }

    #[DataProvider('provideDeleteSignatureException')]
    public function testDeleteSignatureException(array $options, int $code): void
    {
        $this->testException(Request::METHOD_DELETE, self::ITEM, $options, [
            'class' => ClientExceptionInterface::class,
            'code' => $code,
            'message' => null,
        ]);
    }

    public static function provideNotFound(): Generator
    {
        $moder = self::PLACEHOLDERS['TOKENS']['MODER'];
        $patch = ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['message' => 'Message corrigé']];

        yield 'Get unknown' => [Request::METHOD_GET, self::UNKNOWN_ITEM, []];
        yield 'Patch unknown' => [Request::METHOD_PATCH, self::UNKNOWN_ITEM, ['auth_bearer' => $moder, ...$patch]];
        yield 'Delete unknown' => [Request::METHOD_DELETE, self::UNKNOWN_ITEM, ['auth_bearer' => $moder]];
        yield 'Get invalid id' => [Request::METHOD_GET, self::INVALID_ITEM, []];
        yield 'Patch invalid id' => [Request::METHOD_PATCH, self::INVALID_ITEM, ['auth_bearer' => $moder, ...$patch]];
        yield 'Delete invalid id' => [Request::METHOD_DELETE, self::INVALID_ITEM, ['auth_bearer' => $moder]];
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
     * Le texte de l'erreur suit la langue de la requête.
     */
    public function testUnknownSignatureIsReportedInFrench(): void
    {
        $this->fails(Request::METHOD_GET, self::UNKNOWN_ITEM, Response::HTTP_NOT_FOUND, [
            'headers' => ['Accept-Language' => 'fr'],
        ], message: 'Signature introuvable.');
    }

    private function anchorDate(): string
    {
        return (new DateTimeImmutable(SignatureTestDataSeeder::ANCHOR_DATE))->format(DateTimeInterface::ATOM);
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
            self::assertStringContainsString($message, $response->getContent(false));
        }
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<int|string, mixed>
     */
    private function patch(array $payload): array
    {
        return $this->ok(Request::METHOD_PATCH, self::ITEM, [
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $payload,
        ], $this->userModer);
    }

    /**
     * @return array<string, string>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }
}
