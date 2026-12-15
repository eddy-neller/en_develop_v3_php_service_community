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
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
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

    private const string MERGE_PATCH = 'application/merge-patch+json';

    private const array ITEM_SERIALIZATION = [
        'hasKey' => ['userAccountId', 'username', 'city', 'signature', 'createdAt', 'updatedAt'],
        'hasNotKey' => ['status', 'usernameAsOf', 'birthDate', 'dateNaissance'],
    ];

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
                MemberProfile::fromArray(['city' => 'Paris', 'signature' => 'Bonjour à tous']),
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
            ],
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

    private function itemOf(string $username): string
    {
        return self::URL_API_OPE . '/' . $this->userIdOf($username);
    }
}
