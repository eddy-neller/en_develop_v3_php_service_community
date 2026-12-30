<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Member;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\UseCase\Command\DeleteMember\DeleteMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberProfile;
use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use App\Tests\Infrastructure\Double\Storage\InMemoryMemberUserbarStorage;
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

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

    /** `userIdOf('user_member')`, pour les fournisseurs de données, qui sont statiques. */
    private const string MEMBER = '58427483-4f3c-5e58-83d2-fa93cfc074e7';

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

    // ---- Fiche ----

    public function testAVisitorReadsAMember(): void
    {
        $member = $this->ok(Request::METHOD_GET, $this->itemOf('user_member'));

        // Un champ vide est omis (`skip_null_values` d'API Platform) : ni statut, ni date du pseudo.
        self::assertSame(['userAccountId', 'username', 'city', 'job', 'signature', 'nbForumPost', 'createdAt', 'updatedAt'], array_keys($member));
        self::assertSame(
            [$this->userIdOf('user_member'), 'venom', 'Paris', 'Graphiste', 'Bonjour à tous', 0],
            [$member['userAccountId'], $member['username'], $member['city'], $member['job'], $member['signature'], $member['nbForumPost']],
        );
        self::assertSame($member, $this->ok(Request::METHOD_GET, self::URL_API_OPE . '/' . strtoupper($this->userIdOf('user_member'))), 'the identifier is read whatever its case');
        self::assertSame($member, $this->ok(Request::METHOD_GET, self::ME, [], 'user_member'), 'the member reads the same thing');
    }

    /**
     * Le pseudo arrive par le bus : une fiche peut exister avant lui.
     */
    public function testAMemberWithoutAUsernameYetIsRead(): void
    {
        $this->addActiveMember('user_admin', null);

        self::assertSame(['userAccountId', 'nbForumPost', 'createdAt', 'updatedAt'], array_keys($this->ok(Request::METHOD_GET, $this->itemOf('user_admin'))));
    }

    public static function provideMissingMembers(): Generator
    {
        yield 'deleted' => ['user_member_1'];
        yield 'not provisioned yet' => ['user_moder'];
    }

    /**
     * Supprimé ou inconnu : la réponse ne dit pas lequel, en lecture comme en écriture.
     */
    #[DataProvider('provideMissingMembers')]
    public function testAMissingMemberIsNotFound(string $username): void
    {
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['city' => 'Lyon']];
        $notFound = Response::HTTP_NOT_FOUND;

        $this->fails(Request::METHOD_GET, $this->itemOf($username), $notFound, [], null, 'Member not found.');
        $this->fails(Request::METHOD_GET, self::ME, $notFound, [], $username, 'Member not found.');
        $this->fails(Request::METHOD_PATCH, self::ME, $notFound, $patch, $username, 'Member not found.');
        $this->fails(Request::METHOD_PATCH, $this->itemOf($username), $notFound, $patch, 'user_admin', 'Member not found.');
        $this->fails(Request::METHOD_POST, self::ME . '/userbar', $notFound, $this->userbarUpload(self::png(350, 19)), $username, 'Member not found.');
        $this->fails(Request::METHOD_POST, $this->itemOf($username) . '/userbar', $notFound, $this->userbarUpload(self::png(350, 19)), 'user_admin', 'Member not found.');

        self::assertSame(0, InMemoryMemberUserbarStorage::count(), 'nothing is left in the bucket');
    }

    public static function provideRefusedRequests(): Generator
    {
        $item = self::URL_API_OPE . '/' . self::MEMBER;
        $patch = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['city' => 'Lyon']];
        $unauthorized = Response::HTTP_UNAUTHORIZED;
        $forbidden = Response::HTTP_FORBIDDEN;
        $notAllowed = Response::HTTP_METHOD_NOT_ALLOWED;

        yield 'List without token' => [Request::METHOD_GET, self::URL_API_OPE, null, [], $unauthorized];
        yield 'List as member' => [Request::METHOD_GET, self::URL_API_OPE, 'user_member', [], $forbidden];
        yield 'List as moderator' => [Request::METHOD_GET, self::URL_API_OPE, 'user_moder', [], $forbidden];
        yield 'Directory without token' => [Request::METHOD_GET, self::OTHERS, null, [], $unauthorized];
        yield 'Member with an invalid token' => [Request::METHOD_GET, $item, null, ['auth_bearer' => 'x.y.z'], $unauthorized];
        yield 'Not an identifier' => [Request::METHOD_GET, self::URL_API_OPE . '/venom', null, [], Response::HTTP_NOT_FOUND];
        yield 'Me without token' => [Request::METHOD_GET, self::ME, null, [], $unauthorized];

        yield 'Patch me without token' => [Request::METHOD_PATCH, self::ME, null, $patch, $unauthorized];
        yield 'Patch a member without token' => [Request::METHOD_PATCH, $item, null, $patch, $unauthorized];
        yield 'Patch a member as moderator' => [Request::METHOD_PATCH, $item, 'user_moder', $patch, $forbidden];
        // Le membre lui-même passe par `/me`.
        yield 'Patch oneself by identifier' => [Request::METHOD_PATCH, $item, 'user_member', $patch, $forbidden];
        yield 'Patch in plain JSON' => [Request::METHOD_PATCH, self::ME, 'user_member', ['json' => ['city' => 'Lyon']], Response::HTTP_UNSUPPORTED_MEDIA_TYPE];
        yield 'Patch with a broken body' => [Request::METHOD_PATCH, self::ME, 'user_member', ['headers' => $patch['headers'], 'body' => '{'], Response::HTTP_BAD_REQUEST];
        yield 'Patch with null' => [Request::METHOD_PATCH, self::ME, 'user_member', ['headers' => $patch['headers'], 'body' => 'null'], Response::HTTP_BAD_REQUEST];

        // Un membre se crée et se supprime dans identity, jamais ici.
        yield 'Put' => [Request::METHOD_PUT, self::ME, 'user_member', ['json' => ['city' => 'Lyon']], $notAllowed];
        yield 'Post' => [Request::METHOD_POST, self::URL_API_OPE, 'user_admin', ['json' => []], $notAllowed];
        yield 'Delete me' => [Request::METHOD_DELETE, self::ME, 'user_member', [], $notAllowed];
        yield 'Delete a member' => [Request::METHOD_DELETE, $item, 'user_admin', [], $notAllowed];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideRefusedRequests')]
    public function testARefusedRequestChangesNothing(string $method, string $url, ?string $user, array $options, int $code): void
    {
        self::assertSame(self::MEMBER, $this->userIdOf('user_member'));
        $before = $this->ok(Request::METHOD_GET, $this->itemOf('user_member'));

        $this->fails($method, $url, $code, $options, $user);

        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->itemOf('user_member')));
    }

    // ---- Liste et annuaire ----

    public static function provideLists(): Generator
    {
        // Les membres ajoutés par le test, du plus ancien au plus récent : zoe, anna, eric, puis bob.
        $all = ['anna', 'bob', 'eric', 'venom', 'zoe'];

        yield 'By username' => [[], $all];
        yield 'By username, backwards' => [['order' => ['username' => 'desc']], array_reverse($all)];
        yield 'Oldest first' => [['order' => ['createdAt' => 'asc']], ['venom', 'zoe', 'anna', 'eric', 'bob']];
        yield 'Newest first' => [['order' => ['createdAt' => 'desc']], ['bob', 'eric', 'anna', 'zoe', 'venom']];
        yield 'Unknown field' => [['order' => ['city' => 'desc']], $all];
        yield 'Unknown direction' => [['order' => ['username' => 'sideways']], $all];
        yield 'Order without a field' => [['order' => 'username'], $all];

        yield 'Search' => [['q' => ' ÉRI '], ['eric']];
        yield 'Search a letter' => [['q' => 'N'], ['anna', 'venom']];
        yield 'Search without any result' => [['q' => 'nobody'], []];
        yield 'The city is not searched' => [['q' => 'Paris'], []];
        yield 'The job is not searched' => [['q' => 'Graphiste'], []];
        yield 'Search for a percent sign' => [['q' => '%'], []];
        yield 'Search for an underscore' => [['q' => '_'], []];
        yield 'Search that is not UTF-8' => [['q' => "\xFF"], $all];
        yield 'Search given as a list' => [['q' => ['anna']], $all];
        yield 'Empty search' => [['q' => ' '], $all];

        yield 'Second page' => [['page' => 2, 'itemsPerPage' => 3], ['venom', 'zoe'], 5, 2];
        yield 'Second page of a search' => [['q' => 'n', 'page' => 2, 'itemsPerPage' => 1], ['venom'], 2, 2];
        yield 'Beyond the last page' => [['page' => 99], [], 5, 1];
        yield 'More than the maximum per page' => [['itemsPerPage' => 1000], $all];
        yield 'Unreadable page and size' => [['page' => 'abc', 'itemsPerPage' => '0'], $all];
    }

    /**
     * La pierre tombale n'est jamais listée. L'annuaire est la même liste, moins celui qui la consulte :
     * le modérateur, que le bus n'a pas encore provisionné, y voit donc tout le monde.
     *
     * @param array<string, mixed> $query
     * @param list<string>         $expected
     */
    #[DataProvider('provideLists')]
    public function testTheListAndTheDirectoryFilterAndSort(array $query, array $expected, ?int $total = null, ?int $pages = null): void
    {
        foreach (['zoe', 'anna', 'eric', 'bob'] as $day => $username) {
            $this->addActiveMember('user_' . $username, $username, sprintf('2026-12-%02d', $day + 2));
        }

        foreach ([[self::URL_API_OPE, 'user_admin'], [self::OTHERS, 'user_moder']] as [$url, $reader]) {
            $response = $this->request(Request::METHOD_GET, $url, ['query' => $query] + $this->as($reader));
            self::assertNotNull($response);

            self::assertSame($expected, array_column($response->toArray(), 'username'));
            self::assertSame((string) ($total ?? count($expected)), $response->getHeaders()['x-total-count'][0]);
            self::assertSame((string) ($pages ?? min(1, count($expected))), $response->getHeaders()['x-total-pages'][0]);
        }
    }

    public function testAUsernameIsSortedWithoutItsCaseNorItsAccents(): void
    {
        foreach (['Zack', 'zoe', 'Œdipe', 'Éric', 'anna'] as $username) {
            $this->addActiveMember('user_' . $username, $username);
        }

        $sorted = ['anna', 'Éric', 'Œdipe', 'venom', 'Zack', 'zoe'];

        self::assertSame($sorted, array_column($this->ok(Request::METHOD_GET, self::OTHERS, [], 'user_moder'), 'username'));
        self::assertSame(array_reverse($sorted), array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE, ['query' => ['order' => ['username' => 'desc']]], 'user_admin'), 'username'));
    }

    public function testTheDirectoryNeverShowsItsReader(): void
    {
        $this->addActiveMember('user_admin', 'anna');

        self::assertSame(['anna'], array_column($this->ok(Request::METHOD_GET, self::OTHERS, [], 'user_member'), 'username'));
        self::assertSame(['venom'], array_column($this->ok(Request::METHOD_GET, self::OTHERS, [], 'user_admin'), 'username'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::OTHERS, ['query' => ['q' => 'venom']], 'user_member'));
        self::assertSame(['anna', 'venom'], array_column($this->ok(Request::METHOD_GET, self::URL_API_OPE, [], 'user_admin'), 'username'), 'the administrator is in the full list');
    }

    public function testTheListShowsTheSameThingAsTheMember(): void
    {
        self::assertSame([$this->ok(Request::METHOD_GET, $this->itemOf('user_member'))], $this->ok(Request::METHOD_GET, self::URL_API_OPE, [], 'user_admin'));
    }

    // ---- Profil ----

    public static function provideProfiles(): Generator
    {
        $longest = ['city' => str_repeat('é', 30), 'hobbies' => str_repeat('é', 200), 'job' => str_repeat('é', 80), 'quote' => str_repeat('é', 60), 'signature' => str_repeat('é', 150), 'website' => 'https://example.com/' . str_repeat('a', 80)];
        $kept = ['city' => 'Paris', 'job' => 'Graphiste', 'signature' => 'Bonjour à tous'];

        yield 'One field' => [['job' => 'Développeur'], ['job' => 'Développeur'] + $kept];
        yield 'Every field, at its longest' => [$longest, $longest];
        yield 'Shortest values' => [['city' => 'Eu', 'hobbies' => 'Go'], ['city' => 'Eu', 'hobbies' => 'Go'] + $kept];
        yield 'Spaces around' => [['city' => '  Lyon '], ['city' => 'Lyon'] + $kept];
        yield 'Several lines' => [['signature' => "One\nTwo"], ['signature' => "One\nTwo"] + $kept];
        yield 'Website in capitals, with a query' => [['website' => 'HTTP://EXAMPLE.COM/a?b=1#c'], ['website' => 'HTTP://EXAMPLE.COM/a?b=1#c'] + $kept];
        yield 'Website with accents' => [['website' => 'https://exämple.com/été'], ['website' => 'https://exämple.com/été'] + $kept];
        yield 'Website with spaces around' => [['website' => ' https://example.com '], ['website' => 'https://example.com'] + $kept];
        yield 'Longest city with spaces around' => [['city' => ' ' . $longest['city'] . ' '], ['city' => $longest['city']] + $kept];
        yield 'An empty field is cleared' => [['city' => ''], ['job' => 'Graphiste', 'signature' => 'Bonjour à tous']];
        yield 'A blank field is cleared' => [['city' => '   '], ['job' => 'Graphiste', 'signature' => 'Bonjour à tous']];
        yield 'Everything is cleared' => [['city' => '', 'hobbies' => '', 'job' => '', 'quote' => '', 'signature' => '', 'website' => ''], []];
        yield 'What the service decides is not written' => [
            ['city' => 'Lyon', 'username' => 'hack', 'nbForumPost' => 99, 'userbarUrl' => 'x', 'status' => 'deleted', 'userAccountId' => self::MEMBER, 'createdAt' => '2020-01-01'],
            ['city' => 'Lyon'] + $kept,
        ];
    }

    /**
     * Le membre par `/me`, l'administrateur par l'identifiant : la même modification.
     *
     * @param array<string, mixed>  $payload
     * @param array<string, string> $expected
     */
    #[DataProvider('provideProfiles')]
    public function testAProfileIsReadAsItWasWritten(array $payload, array $expected): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->itemOf('user_member'));

        foreach ([[self::ME, 'user_member'], [$this->itemOf('user_member'), 'user_admin']] as [$url, $writer]) {
            $after = $this->patchProfile($url, $payload, $writer);

            self::assertEquals($expected, array_intersect_key($after, array_flip(['city', 'hobbies', 'job', 'quote', 'signature', 'website'])));
            self::assertSame(['venom', 0, $before['createdAt']], [$after['username'], $after['nbForumPost'], $after['createdAt']]);
            self::assertArrayNotHasKey('userbarUrl', $after);
            self::assertNotSame($before['updatedAt'], $after['updatedAt']);
            self::assertSame($after, $this->ok(Request::METHOD_GET, $this->itemOf('user_member')));
        }
    }

    public static function provideProfilesWithoutEffect(): Generator
    {
        yield 'Nothing' => [[]];
        yield 'Null' => [['city' => null, 'website' => null]];
        yield 'Same values' => [['city' => ' Paris ', 'job' => 'Graphiste']];
        yield 'Already empty' => [['hobbies' => '', 'website' => '']];
        yield 'A blank website clears it' => [['website' => '   ']];
        yield 'What the service decides' => [['username' => 'hack', 'nbForumPost' => 99]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideProfilesWithoutEffect')]
    public function testAProfileThatChangesNothingKeepsTheDate(array $payload): void
    {
        self::assertSame($this->ok(Request::METHOD_GET, $this->itemOf('user_member')), $this->patchProfile(self::ME, $payload, 'user_member'));
    }

    public static function provideRefusedProfiles(): Generator
    {
        $invalid = Response::HTTP_UNPROCESSABLE_ENTITY;
        $unreadable = Response::HTTP_BAD_REQUEST;

        foreach (['city' => 30, 'hobbies' => 200, 'job' => 80, 'quote' => 60, 'signature' => 150] as $field => $max) {
            yield ucfirst($field) . ' too long' => [[$field => str_repeat('é', $max + 1)], $invalid, sprintf('%s: This value is too long. It should have %d characters or less.', $field, $max)];
            yield ucfirst($field) . ' too short' => [[$field => ' P '], $invalid, sprintf('The %s must be between 2 and %d characters long.', $field, $max)];
        }

        yield 'Website too long' => [['website' => 'https://example.com/' . str_repeat('a', 81)], $invalid, 'website: This value is too long. It should have 100 characters or less.'];
        foreach (['not an url', 'example.com', '//example.com', 'ftp://example.com', 'javascript:alert(1)//example.com', 'https://example.com/"><script>', 'https://example.com/a b'] as $website) {
            yield sprintf('Website %s', $website) => [['website' => $website], $invalid, 'website: This value is not a valid URL.'];
        }

        yield 'Website without a domain' => [['website' => 'https://localhost'], $invalid, 'website: This URL is missing a top-level domain.'];
        yield 'City is a number' => [['city' => 5], $unreadable, 'The input data is misformatted.'];
        yield 'City is a list' => [['city' => ['Paris']], $unreadable, 'The input data is misformatted.'];
        yield 'City with a null character' => [['city' => "Pa\0ris"], $invalid, 'A text cannot contain control characters.'];

        // Une seule erreur annule toute la modification.
        yield 'The city does not change without the job' => [['city' => 'Lyon', 'job' => 'x'], $invalid, 'The job must be between 2 and 80 characters long.'];
        yield 'Every mistake at once' => [['city' => str_repeat('a', 31), 'website' => 'nope'], $invalid, "city: This value is too long. It should have 30 characters or less.\nwebsite: This value is not a valid URL."];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('provideRefusedProfiles')]
    public function testARefusedProfileChangesNothing(array $payload, int $code, string $message): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->itemOf('user_member'));

        foreach ([[self::ME, 'user_member'], [$this->itemOf('user_member'), 'user_admin']] as [$url, $writer]) {
            $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], $writer, $message);
        }

        self::assertSame($before, $this->ok(Request::METHOD_GET, $this->itemOf('user_member')));
    }

    // ---- Userbar ----

    public static function provideUserbars(): Generator
    {
        yield 'PNG' => [self::png(350, 19), 'png'];
        yield 'GIF' => [self::gif(350, 19), 'gif'];
        yield 'JPEG' => [self::jpeg(350, 19), 'jpg'];
        yield 'The heaviest' => [str_pad(self::png(350, 19), 204800, "\0"), 'png'];
    }

    /**
     * Le nom et le type annoncés par le client ne comptent pas : le contenu décide de l'extension.
     */
    #[DataProvider('provideUserbars')]
    public function testAUserbarReplacesThePreviousOne(string $contents, string $extension): void
    {
        $before = $this->ok(Request::METHOD_GET, $this->itemOf('user_member'));

        $first = $this->ok(Request::METHOD_POST, self::ME . '/userbar', $this->userbarUpload($contents), 'user_member');
        $second = $this->ok(Request::METHOD_POST, $this->itemOf('user_member') . '/userbar', $this->userbarUpload($contents), 'user_admin');

        self::assertMatchesRegularExpression('#^/uploads/images/community/userbar/[a-f0-9]{32}\.' . $extension . '$#', $second['userbarUrl']);
        self::assertNotSame($first['userbarUrl'], $second['userbarUrl']);
        self::assertTrue(InMemoryMemberUserbarStorage::has(basename($second['userbarUrl'])));
        self::assertSame(1, InMemoryMemberUserbarStorage::count(), 'the previous file is removed');

        self::assertEquals(['userbarUrl' => $second['userbarUrl'], 'updatedAt' => $second['updatedAt']] + $before, $second, 'the rest of the profile is kept');
        self::assertNotSame($before['updatedAt'], $second['updatedAt']);
        self::assertSame($second, $this->ok(Request::METHOD_GET, $this->itemOf('user_member')));
    }

    /**
     * Le type retenu est celui que lit `SymfonyFileAdapter` dans le contenu, jamais celui que
     * déclare le client : un texte annoncé `image/png` est vu comme `text/plain`.
     */
    public static function provideRefusedUserbars(): Generator
    {
        $wrongSize = 'The userbar must be exactly 350x19 pixels.';

        yield 'One pixel too wide' => [self::png(351, 19), $wrongSize];
        yield 'One pixel too narrow' => [self::png(349, 19), $wrongSize];
        yield 'One pixel too high' => [self::png(350, 20), $wrongSize];
        yield 'Turned' => [self::png(19, 350), $wrongSize];
        yield 'GIF of the wrong size' => [self::gif(1, 1), $wrongSize];
        yield 'Too heavy' => [str_pad(self::png(350, 19), 204801, "\0"), 'The userbar must be at most 204800 bytes.'];
        yield 'Cut after its first bytes' => [substr(self::png(350, 19), 0, 20), 'The userbar cannot be read.'];
        yield 'Empty file' => ['', 'Please upload a userbar.'];
        yield 'Not an image' => ['not-an-image', 'Please upload a valid userbar (PNG, GIF or JPEG), "text/plain" given.'];
        // Un SVG peut porter un script, exécuté dans le navigateur de qui l'ouvre.
        yield 'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" width="350" height="19"/>', 'Please upload a valid userbar (PNG, GIF or JPEG), "image/svg+xml" given.'];
    }

    #[DataProvider('provideRefusedUserbars')]
    public function testARefusedUserbarLeavesTheCurrentOne(string $contents, string $message): void
    {
        $current = $this->ok(Request::METHOD_POST, self::ME . '/userbar', $this->userbarUpload(self::png(350, 19)), 'user_member');

        foreach ([[self::ME, 'user_member'], [$this->itemOf('user_member'), 'user_admin']] as [$url, $writer]) {
            $this->fails(Request::METHOD_POST, $url . '/userbar', Response::HTTP_UNPROCESSABLE_ENTITY, $this->userbarUpload($contents), $writer, $message);
        }

        self::assertSame($current, $this->ok(Request::METHOD_GET, $this->itemOf('user_member')));
        self::assertTrue(InMemoryMemberUserbarStorage::has(basename($current['userbarUrl'])));
        self::assertSame(1, InMemoryMemberUserbarStorage::count(), 'a refused file is never stored');
    }

    public function testAUserbarIsSentAsAFileByItsMemberOrAnAdministrator(): void
    {
        $url = self::ME . '/userbar';
        $multipart = ['headers' => ['Content-Type' => 'multipart/form-data']];
        $upload = $this->userbarUpload(self::png(350, 19));

        $this->fails(Request::METHOD_POST, $url, Response::HTTP_UNAUTHORIZED, $upload);
        $this->fails(Request::METHOD_POST, $this->itemOf('user_member') . '/userbar', Response::HTTP_FORBIDDEN, $upload, 'user_moder');
        $this->fails(Request::METHOD_POST, $this->itemOf('user_member') . '/userbar', Response::HTTP_FORBIDDEN, $upload, 'user_member');
        $this->fails(Request::METHOD_POST, $url, Response::HTTP_UNPROCESSABLE_ENTITY, $multipart, 'user_member', 'userbarFile: Please upload a userbar.');
        $this->fails(Request::METHOD_POST, $url, Response::HTTP_BAD_REQUEST, $multipart + ['extra' => ['parameters' => ['userbarFile' => 'userbar.png']]], 'user_member', 'The input data is misformatted.');
        $this->fails(Request::METHOD_POST, $url, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['json' => []], 'user_member');
        $this->fails(Request::METHOD_DELETE, $url, Response::HTTP_METHOD_NOT_ALLOWED, [], 'user_member');

        self::assertSame(0, InMemoryMemberUserbarStorage::count());
        self::assertArrayNotHasKey('userbarUrl', $this->ok(Request::METHOD_GET, $this->itemOf('user_member')));
    }

    public function testARefusalSpeaksTheLanguageOfTheRequest(): void
    {
        $french = ['Accept-Language' => 'fr'];
        $upload = $this->userbarUpload(self::png(1, 1));
        $upload['headers'] += $french;

        $this->fails(Request::METHOD_POST, self::ME . '/userbar', Response::HTTP_UNPROCESSABLE_ENTITY, $upload, 'user_member', 'La userbar doit mesurer exactement 350x19 pixels.');
        $this->fails(Request::METHOD_PATCH, self::ME, Response::HTTP_UNPROCESSABLE_ENTITY, ['headers' => ['Content-Type' => self::MERGE_PATCH] + $french, 'json' => ['website' => 'x']], 'user_member', "website: Cette valeur n'est pas une URL valide.");
        $this->fails(Request::METHOD_GET, $this->itemOf('user_moder'), Response::HTTP_NOT_FOUND, ['headers' => $french], null, 'Membre introuvable.');
    }

    /**
     * Deux envois simultanés remplaceraient sinon la même userbar : l'un des deux nouveaux fichiers
     * resterait stocké pour toujours, comme celui envoyé pendant la suppression du compte.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testAMemberIsLockedWhileItsUserbarChanges(bool $deleted): void
    {
        self::assertFalse($this->hasLockedARowOf('member'));

        if ($deleted) {
            $commands = self::getContainer()->get(CommandBusInterface::class);
            self::assertInstanceOf(CommandBusInterface::class, $commands);
            $commands->dispatch(new DeleteMemberCommand($this->userIdOf('user_member')));
        } else {
            $this->ok(Request::METHOD_POST, self::ME . '/userbar', $this->userbarUpload(self::png(350, 19)), 'user_member');
        }

        self::assertTrue($this->hasLockedARowOf('member'));
    }

    // ---- Outils ----

    /**
     * @param array<string, mixed> $options
     *
     * @return array<mixed>
     */
    private function ok(string $method, string $url, array $options = [], ?string $user = null): array
    {
        $response = $this->request($method, $url, $options + $this->as($user));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $response->getContent(false));

        return $response->toArray(false);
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
            self::assertSame($message, $response->toArray(false)['detail']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<mixed>
     */
    private function patchProfile(string $url, array $payload, string $user): array
    {
        return $this->ok(Request::METHOD_PATCH, $url, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], $user);
    }

    /**
     * @return array<string, mixed>
     */
    private function userbarUpload(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'userbar-api-');
        if (false === $path) {
            self::fail('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['userbarFile' => new UploadedFile($path, 'userbar.php', 'image/png', null, true)]],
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

    /**
     * L'en-tête suffit : `getimagesize()` ne lit que lui.
     */
    private static function gif(int $width, int $height): string
    {
        return substr_replace(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true), pack('vv', $width, $height), 6, 4);
    }

    private static function jpeg(int $width, int $height): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
            . "\xFF\xC0\x00\x11\x08" . pack('nn', $height, $width) . "\x03\x01\x22\x00\x02\x11\x01\x03\x11\x01\xFF\xD9";
    }

    private function itemOf(string $username): string
    {
        return self::URL_API_OPE . '/' . $this->userIdOf($username);
    }

    /**
     * Un membre reçu du bus ; `null` : son pseudo n'est pas encore connu.
     */
    private function addActiveMember(string $account, ?string $username, string $date = '2026-12-01'): void
    {
        $container = self::getContainer();
        $members = $container->get(MemberRepositoryInterface::class);
        $transactional = $container->get(TransactionalInterface::class);

        if (!$members instanceof MemberRepositoryInterface || !$transactional instanceof TransactionalInterface) {
            throw new RuntimeException('Member test data services not found.');
        }

        $at = new DateTimeImmutable($date . ' 10:00:00');
        $transactional->transactional(function () use ($members, $account, $username, $at): void {
            $members->add(Member::provision(UserAccountId::fromString(Uuid::uuid5(Uuid::NAMESPACE_OID, $account)->toString()), null === $username ? null : MemberUsername::fromString($username), $at, $at));
        });
        $this->getManager()->clear();
    }
}
