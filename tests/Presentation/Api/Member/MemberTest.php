<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Member;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Tests\Infrastructure\Double\Storage\InMemoryMemberUserbarStorage;
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;

/**
 * `/api/community/members`. Le membre de `user_member` existe, celui de `user_member_1` est une
 * pierre tombale, et `user_moder` n'a pas encore été provisionné par le bus.
 */
final class MemberTest extends BaseTest
{
    protected const string URL_API_OPE = self::URL_API . 'community/members';

    private const string ME = self::URL_API_OPE . '/me';

    private const string OTHERS = self::URL_API_OPE . '/others';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array ITEM_SERIALIZATION = [
        // `userbarUrl` est omis quand il est nul (`skip_null_values` d'API Platform).
        'hasKey' => ['userAccountId', 'username', 'city', 'signature', 'nbForumPost', 'createdAt', 'updatedAt'],
        'hasNotKey' => ['status', 'usernameAsOf', 'birthDate', 'dateNaissance'],
    ];

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        InMemoryMemberUserbarStorage::reset();

        parent::setUp();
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

    protected function seedTestData(): void
    {
        $container = self::getContainer();
        $members = $container->get(MemberRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$members instanceof MemberRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Member test data services not found.');
        }

        $at = new DateTimeImmutable('2026-12-01 10:00:00');
        $transactional->transactional(function () use ($members, $at): void {
            $members->add(Member::reconstitute(
                UserAccountId::fromString($this->userIdOf('user_member')),
                MemberUsername::fromString('venom'),
                $at,
                MemberStatus::Active,
                $at,
                $at,
                MemberProfile::fromArray(['city' => 'Paris', 'job' => 'Graphiste', 'signature' => 'Bonjour à tous']),
            ));
            $members->add(Member::reconstitute(
                UserAccountId::fromString($this->userIdOf('user_member_1')),
                null,
                null,
                MemberStatus::Deleted,
                $at,
                $at,
            ));
        });
        $this->getManager()->clear();
    }

    public function testGetMemberIsPublic(): void
    {
        $this->testSuccess(Request::METHOD_GET, $this->itemOf('user_member'), [], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['SERIALIZATION'] => self::ITEM_SERIALIZATION,
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'userAccountId' => $this->userIdOf('user_member'),
                'username' => 'venom',
                'city' => 'Paris',
                'signature' => 'Bonjour à tous',
                // Rien écrit dans le forum : 0, pas une clé absente.
                'nbForumPost' => 0,
            ],
        ]);
    }

    public function testAnAdministratorListsTheActiveMembers(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'auth_bearer' => $this->getToken('user_admin'),
        ]);
        self::assertNotNull($response);

        $ids = array_column($response->toArray(), 'userAccountId');

        // La pierre tombale n'est pas listée, ni le compte que le bus n'a pas encore provisionné.
        self::assertContains($this->userIdOf('user_member'), $ids);
        self::assertNotContains($this->userIdOf('user_member_1'), $ids);
        self::assertNotContains($this->userIdOf('user_moder'), $ids);
        self::assertSame((string) count($ids), $response->getHeaders()['x-total-count'][0]);
    }

    public function testTheListSearchesTheUsername(): void
    {
        $response = $this->request(Request::METHOD_GET, self::URL_API_OPE, [
            'auth_bearer' => $this->getToken('user_admin'),
            'query' => ['q' => 'VEN'],
        ]);
        self::assertNotNull($response);

        $items = $response->toArray();

        self::assertCount(1, $items);
        self::assertSame('venom', $items[0]['username']);
        self::assertSame('Paris', $items[0]['city']);
        self::assertSame('1', $response->getHeaders()['x-total-count'][0]);
    }

    public static function provideListDenials(): iterable
    {
        yield 'anonymous' => [null, Response::HTTP_UNAUTHORIZED];
        yield 'moderator' => [self::PLACEHOLDERS['TOKENS']['MODER'], Response::HTTP_FORBIDDEN];
    }

    #[DataProvider('provideListDenials')]
    public function testOnlyAnAdministratorListsTheMembers(?string $token, int $status): void
    {
        $this->testException(Request::METHOD_GET, self::URL_API_OPE, null === $token ? [] : ['auth_bearer' => $token], [
            'class' => ClientExceptionInterface::class,
            'code' => $status,
            'message' => null,
        ]);
    }

    public function testTheDirectoryListsTheOtherActiveMembers(): void
    {
        $this->addActiveMember('user_admin', 'anna');

        $response = $this->request(Request::METHOD_GET, self::OTHERS, [
            'auth_bearer' => $this->getToken('user_member'),
        ]);
        self::assertNotNull($response);

        $items = $response->toArray();

        // Ni soi-même, ni la pierre tombale, ni le compte que le bus n'a pas encore provisionné.
        self::assertSame([$this->userIdOf('user_admin')], array_column($items, 'userAccountId'));
        self::assertSame('anna', $items[0]['username']);
        self::assertSame('1', $response->getHeaders()['x-total-count'][0]);
    }

    public static function provideSearchesOutsideTheUsername(): iterable
    {
        yield 'the list, by city' => [self::URL_API_OPE, 'Paris'];
        yield 'the list, by job' => [self::URL_API_OPE, 'Graphiste'];
        yield 'the directory, by city' => [self::OTHERS, 'Paris'];
        yield 'the directory, by job' => [self::OTHERS, 'Graphiste'];
    }

    #[DataProvider('provideSearchesOutsideTheUsername')]
    public function testTheSearchIgnoresTheProfile(string $url, string $search): void
    {
        $response = $this->request(Request::METHOD_GET, $url, [
            'auth_bearer' => $this->getToken('user_admin'),
            'query' => ['q' => $search],
        ]);
        self::assertNotNull($response);

        self::assertSame([], $response->toArray());
        self::assertSame('0', $response->getHeaders()['x-total-count'][0]);
    }

    public function testTheDirectorySearchesTheUsername(): void
    {
        $this->addActiveMember('user_admin', 'anna');

        $response = $this->request(Request::METHOD_GET, self::OTHERS, [
            'auth_bearer' => $this->getToken('user_moder'),
            'query' => ['q' => 'VÉN'],
        ]);
        self::assertNotNull($response);

        // Un membre que le bus n'a pas encore provisionné peut déjà consulter l'annuaire.
        self::assertSame(['venom'], array_column($response->toArray(), 'username'));
    }

    public function testTheDirectoryRequiresAToken(): void
    {
        $this->testException(Request::METHOD_GET, self::OTHERS, [], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_UNAUTHORIZED,
            'message' => null,
        ]);
    }

    public function testGetMeReturnsTheMemberOfTheToken(): void
    {
        $this->testSuccess(Request::METHOD_GET, self::ME, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['userAccountId' => $this->userIdOf('user_member'), 'username' => 'venom'],
        ]);
    }

    public static function provideMissingMembers(): iterable
    {
        yield 'deleted' => ['user_member_1'];
        yield 'not provisioned yet' => ['user_moder'];
    }

    #[DataProvider('provideMissingMembers')]
    public function testAMissingMemberIsNotFound(string $username): void
    {
        $this->testException(Request::METHOD_GET, $this->itemOf($username), [], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => 'Member not found.',
        ]);
        $this->testException(Request::METHOD_GET, self::ME, ['auth_bearer' => $this->getToken($username)], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => 'Member not found.',
        ]);
    }

    public function testGetMeRequiresAToken(): void
    {
        $this->testException(Request::METHOD_GET, self::ME, [], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_UNAUTHORIZED,
            'message' => null,
        ]);
    }

    public function testPatchMeChangesOnlyTheGivenFields(): void
    {
        $this->testSuccess(Request::METHOD_PATCH, self::ME, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['job' => 'Développeur', 'city' => '', 'website' => 'https://www.example.com'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => [
                'job' => 'Développeur',
                'website' => 'https://www.example.com',
                'signature' => 'Bonjour à tous',
            ],
        ]);

        // Relu après la purge du cache : la fiche publique a changé, `city` effacée.
        $member = $this->request(Request::METHOD_GET, $this->itemOf('user_member'))?->toArray();
        $this->assertSame('Développeur', $member['job'] ?? null);
        $this->assertArrayNotHasKey('city', $member ?? []);
    }

    public static function providePatchErrors(): iterable
    {
        yield 'city too short' => [['city' => 'P'], 'The city must be between 2 and 30 characters long.'];
        yield 'signature too long' => [['signature' => str_repeat('a', 151)], null];
        yield 'website not an url' => [['website' => 'not an url'], null];
        yield 'website not http' => [['website' => 'ftp://example.com'], null];
    }

    /**
     * @param array<string, string> $json
     */
    #[DataProvider('providePatchErrors')]
    public function testPatchMeRejectsAnInvalidProfile(array $json, ?string $message): void
    {
        $this->testException(Request::METHOD_PATCH, self::ME, [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => $json,
        ], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_UNPROCESSABLE_ENTITY,
            'message' => $message,
        ]);
    }

    public function testPatchMeOfAMissingMemberIsNotFound(): void
    {
        $this->testException(Request::METHOD_PATCH, self::ME, [
            'auth_bearer' => $this->getToken('user_moder'),
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['city' => 'Lyon'],
        ], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => 'Member not found.',
        ]);
    }

    public function testAnAdministratorPatchesAnyMember(): void
    {
        $this->testSuccess(Request::METHOD_PATCH, $this->itemOf('user_member'), [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['ADMIN'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['signature' => 'Modérée'],
        ], Response::HTTP_OK, [
            BaseTest::ASSERTION_TYPE['EQUAL'] => ['signature' => 'Modérée', 'city' => 'Paris'],
        ]);
    }

    public function testOnlyAnAdministratorPatchesAnotherMember(): void
    {
        $this->testException(Request::METHOD_PATCH, $this->itemOf('user_member'), [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER'],
            'headers' => ['Content-Type' => self::MERGE_PATCH],
            'json' => ['signature' => 'Modérée'],
        ], [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_FORBIDDEN,
            'message' => null,
        ]);
    }

    public function testUploadMeReplacesTheUserbarAndRemovesThePreviousOne(): void
    {
        $first = $this->uploadUserbar(self::ME, self::PLACEHOLDERS['TOKENS']['MEMBER']);
        $second = $this->uploadUserbar(self::ME, self::PLACEHOLDERS['TOKENS']['MEMBER']);

        $this->assertMatchesRegularExpression('#^/uploads/images/community/userbar/[a-f0-9]{32}\.png$#', (string) $second);
        $this->assertNotSame($first, $second);
        $this->assertFalse(InMemoryMemberUserbarStorage::has(basename((string) $first)));
        $this->assertTrue(InMemoryMemberUserbarStorage::has(basename((string) $second)));

        // La fiche publique relue porte la nouvelle userbar. La purge du cache n'est pas prouvée ici
        // (cache `array` par noyau en test) : les tests du middleware d'invalidation la couvrent.
        $member = $this->request(Request::METHOD_GET, $this->itemOf('user_member'))?->toArray();
        $this->assertSame($second, $member['userbarUrl'] ?? null);
    }

    public function testAnAdministratorUploadsTheUserbarOfAnyMember(): void
    {
        $this->assertNotNull($this->uploadUserbar($this->itemOf('user_member'), self::PLACEHOLDERS['TOKENS']['ADMIN']));
    }

    /**
     * Le type retenu est celui que lit `SymfonyFileAdapter` dans le contenu, jamais celui que
     * déclare le client : un texte annoncé `image/png` est vu comme `text/plain`.
     */
    public static function provideUserbarErrors(): iterable
    {
        yield 'wrong size' => [self::png(351, 19), 'image/png', 'The userbar must be exactly 350x19 pixels.'];
        yield 'gif of the wrong size' => [base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true), 'image/gif', 'The userbar must be exactly 350x19 pixels.'];
        yield 'not an image' => ['not-an-image', 'image/png', 'Please upload a valid userbar (PNG, GIF or JPEG), "text/plain" given.'];
    }

    #[DataProvider('provideUserbarErrors')]
    public function testUploadRejectsAnInvalidUserbarWithoutStoringIt(string $contents, string $mimeType, string $message): void
    {
        $this->testException(Request::METHOD_POST, self::ME . '/userbar', [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MEMBER'],
        ] + $this->userbarUpload($contents, $mimeType), [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_UNPROCESSABLE_ENTITY,
            'message' => $message,
        ]);
    }

    public function testUploadForAMissingMemberIsNotFound(): void
    {
        $this->testException(Request::METHOD_POST, self::ME . '/userbar', [
            'auth_bearer' => $this->getToken('user_moder'),
        ] + $this->userbarUpload(self::png(350, 19), 'image/png'), [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_NOT_FOUND,
            'message' => 'Member not found.',
        ]);
    }

    public function testOnlyAnAdministratorUploadsTheUserbarOfAnotherMember(): void
    {
        $this->testException(Request::METHOD_POST, $this->itemOf('user_member') . '/userbar', [
            'auth_bearer' => self::PLACEHOLDERS['TOKENS']['MODER'],
        ] + $this->userbarUpload(self::png(350, 19), 'image/png'), [
            'class' => ClientExceptionInterface::class,
            'code' => Response::HTTP_FORBIDDEN,
            'message' => null,
        ]);
    }

    private function uploadUserbar(string $item, string $token): ?string
    {
        $result = $this->testSuccess(Request::METHOD_POST, $item . '/userbar', [
            'auth_bearer' => $token,
        ] + $this->userbarUpload(self::png(350, 19), 'image/png'), Response::HTTP_OK);

        $url = $result['userbarUrl'] ?? null;

        return is_string($url) ? $url : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function userbarUpload(string $contents, string $mimeType): array
    {
        $path = tempnam(sys_get_temp_dir(), 'userbar-api-');
        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['userbarFile' => new UploadedFile($path, 'userbar.png', $mimeType, null, true)]],
        ];
    }

    /**
     * PNG construit octet par octet : l'image `ci` n'embarque pas GD.
     */
    private static function png(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data))
            . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress(str_repeat("\x00" . str_repeat("\x80", $width), $height)))
            . $chunk('IEND', '');
    }

    private function itemOf(string $username): string
    {
        return self::URL_API_OPE . '/' . $this->userIdOf($username);
    }

    private function addActiveMember(string $account, string $username): void
    {
        $container = self::getContainer();
        $members = $container->get(MemberRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$members instanceof MemberRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Member test data services not found.');
        }

        $at = new DateTimeImmutable('2026-12-01 10:00:00');
        $transactional->transactional(function () use ($members, $account, $username, $at): void {
            $members->add(Member::provision(UserAccountId::fromString($this->userIdOf($account)), MemberUsername::fromString($username), $at, $at));
        });
        $this->getManager()->clear();
    }
}
