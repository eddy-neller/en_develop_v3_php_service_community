<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Guestbook;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Tests\Presentation\Api\BaseTest;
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

    public static function provideColSignature(): Generator
    {
        $assertions = [BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::COLLECTION_SERIALIZATION];

        yield 'Normal' => [[], $assertions];
        yield 'Pagin' => [
            ['query' => self::generateQuery(['page' => self::PAGIN_PAGE, 'ipp' => self::PAGIN_IPP])],
            $assertions,
        ];
        yield 'Order' => [
            ['query' => self::generateQuery(['filters' => [['filter' => 'order', 'field' => 'createdAt', 'sort' => 'DESC']]])],
            $assertions,
        ];
    }

    #[DataProvider('provideColSignature')]
    public function testColSignature(array $options, array $asserts): void
    {
        $this->testSuccess(Request::METHOD_GET, self::URL_API_OPE, $options, Response::HTTP_OK, $asserts);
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
        // La longueur est vérifiée avant le trim par le DTO : c'est le Domain qui refuse une
        // signature faite d'espaces.
        yield 'Blank author' => [
            ['json' => ['auteur' => '     ', 'message' => 'Bravo pour le site']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'The author cannot be empty.',
        ];
        yield 'Author is not a string' => [
            ['json' => ['auteur' => ['Eddy'], 'message' => 'Bravo pour le site']],
            Response::HTTP_BAD_REQUEST,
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

    public static function providePatchSignatureException(): Generator
    {
        yield 'No token' => [[], Response::HTTP_UNAUTHORIZED, null];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN, null];
        yield 'Message too short' => [
            ['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER'], 'json' => ['message' => 'abc']],
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'message: The message must be at least 4 characters long.',
        ];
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

    public function testDeleteSignatureByModerator(): void
    {
        $this->testSuccess(Request::METHOD_DELETE, self::ITEM, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER'],
        ], Response::HTTP_NO_CONTENT);

        $this->testException(Request::METHOD_GET, self::ITEM, [], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => null,
        ]);
    }

    public static function provideDeleteSignatureException(): Generator
    {
        yield 'No token' => [[], Response::HTTP_UNAUTHORIZED];
        yield 'Member' => [['auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER']], Response::HTTP_FORBIDDEN];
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
}
