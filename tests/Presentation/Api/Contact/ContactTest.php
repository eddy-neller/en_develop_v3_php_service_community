<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Contact;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\UseCase\Command\DeleteMemberContacts\DeleteMemberContactsCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Tests\Presentation\Api\BaseTest;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrat de `/api/users/me/contacts*` de l'API en_develop_v2, aux écarts près que décrit
 * `ContactResource`. Jeu de données : `ContactTestDataSeeder`.
 *
 * `user_member` est en contact avec `user_moder`, a reçu une demande de `user_member_1` et a vu la
 * sienne ignorée par `user_admin`. `user_moder_1` a demandé `user_moder`, sans réponse.
 */
final class ContactTest extends BaseTest
{
    private const string CONTACTS = self::URL_API . 'community/contacts';

    private const string ACCEPTED = self::CONTACTS . '/' . ContactTestDataSeeder::ACCEPTED_ID;

    private const string PENDING = self::CONTACTS . '/' . ContactTestDataSeeder::PENDING_ID;

    private const string IGNORED = self::CONTACTS . '/' . ContactTestDataSeeder::IGNORED_ID;

    private const string UNKNOWN_ID = '550e8400-e29b-41d4-a716-446655440099';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    protected function seedTestData(): void
    {
        $contacts = self::getContainer()->get(ContactRepositoryInterface::class);

        if (!$contacts instanceof ContactRepositoryInterface) {
            throw new RuntimeException('Contact test data services not found.');
        }

        $userIds = [];
        foreach (['user_admin', 'user_moder', 'user_moder_1', 'user_member', 'user_member_1'] as $username) {
            $userIds[$username] = $this->userIdOf($username);
        }

        new ContactTestDataSeeder($contacts, $this->getManager()->getConnection())->seed($userIds);
        $this->getManager()->clear();
    }

    // ------------------------------------------------------------------ lecture

    public static function provideEndpoints(): Generator
    {
        yield 'contacts' => [Request::METHOD_GET, self::CONTACTS];
        yield 'received' => [Request::METHOD_GET, self::CONTACTS . '/received'];
        yield 'sent' => [Request::METHOD_GET, self::CONTACTS . '/sent'];
        yield 'count' => [Request::METHOD_GET, self::CONTACTS . '/received/count'];
        yield 'with a member' => [Request::METHOD_GET, self::CONTACTS . '/with/' . self::UNKNOWN_ID];
        yield 'item' => [Request::METHOD_GET, self::ACCEPTED];
        yield 'request' => [Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => self::UNKNOWN_ID]]];
        yield 'answer' => [Request::METHOD_PATCH, self::PENDING, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => 'accepted']]];
        yield 'withdraw' => [Request::METHOD_DELETE, self::IGNORED];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideEndpoints')]
    public function testEveryEndpointRequiresAnAccount(string $method, string $url, array $options = []): void
    {
        $this->fails($method, $url, Response::HTTP_UNAUTHORIZED, $options);
    }

    public function testColContactsAreTheAcceptedRequestsOnBothSides(): void
    {
        $asRequester = $this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_member');
        $asRecipient = $this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_moder');

        self::assertSame([ContactTestDataSeeder::ACCEPTED_ID], array_column($asRequester, 'id'));
        self::assertSame([ContactTestDataSeeder::ACCEPTED_ID], array_column($asRecipient, 'id'));
        self::assertSame('accepted', $asRequester[0]['state']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_member'), 'username' => 'member'], $asRequester[0]['requester']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_moder'), 'username' => 'moder'], $asRequester[0]['recipient']);
        self::assertArrayHasKey('createdAt', $asRequester[0]);
        self::assertArrayHasKey('updatedAt', $asRequester[0]);
    }

    public static function provideBoxes(): Generator
    {
        yield 'Received' => ['/received', [], [ContactTestDataSeeder::PENDING_ID]];
        yield 'Received and ignored' => ['/received', ['state' => 'ignored'], []];
        yield 'Sent, newest first' => ['/sent', [], [ContactTestDataSeeder::IGNORED_ID, ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'Sent and accepted' => ['/sent', ['state' => 'accepted'], [ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'Sent and pending' => ['/sent', ['state' => 'asked'], [ContactTestDataSeeder::IGNORED_ID]];
        yield 'Sent, with an unreadable state left out' => ['/sent', ['state' => ['asked', "\xFF"]], [ContactTestDataSeeder::IGNORED_ID]];
        yield 'Sent and still open' => ['/sent', ['state' => ['asked', 'ignored']], [ContactTestDataSeeder::IGNORED_ID]];
    }

    /**
     * @param array<string, string|list<string>> $query
     * @param list<string>                       $expectedIds
     */
    #[DataProvider('provideBoxes')]
    public function testColBoxesListTheRequestsOfTheMember(string $box, array $query, array $expectedIds): void
    {
        $response = $this->request(Request::METHOD_GET, self::CONTACTS . $box, ['query' => $query] + $this->as('user_member'));

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame($expectedIds, array_column($response->toArray(), 'id'));
        self::assertSame((string) count($expectedIds), $response->getHeaders()['x-total-count'][0]);
    }

    public function testColWithAnUnknownStateIsRefused(): void
    {
        $this->fails(Request::METHOD_GET, self::CONTACTS . '/sent', Response::HTTP_UNPROCESSABLE_ENTITY, ['query' => ['state' => 'blocked']], 'user_member', 'is not a contact state');
    }

    public function testCountShowsTheRequestsAwaitingAnAnswer(): void
    {
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_member'));
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_moder'));
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_member_1'));
    }

    public static function provideMembersOfTheRequest(): Generator
    {
        yield 'Its author' => ['user_member_1'];
        yield 'Its recipient' => ['user_member'];
    }

    #[DataProvider('provideMembersOfTheRequest')]
    public function testGetRequestAsOneOfItsMembers(string $username): void
    {
        $contact = $this->ok(Request::METHOD_GET, self::PENDING, [], $username);

        self::assertSame('asked', $contact['state']);
        self::assertSame('member1', $contact['requester']['username']);
        self::assertSame('member', $contact['recipient']['username']);
    }

    public function testGetRequestDoesNotExistForTheOthers(): void
    {
        $this->fails(Request::METHOD_GET, self::PENDING, Response::HTTP_NOT_FOUND, [], 'user_admin');
        $this->fails(Request::METHOD_GET, self::CONTACTS . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, [], 'user_member');
    }

    public static function provideLinks(): Generator
    {
        yield 'A contact, as its author' => ['user_member', 'user_moder', [ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'A contact, as its recipient' => ['user_moder', 'user_member', [ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'A received request' => ['user_member', 'user_member_1', [ContactTestDataSeeder::PENDING_ID]];
        yield 'A sent request, ignored' => ['user_member', 'user_admin', [ContactTestDataSeeder::IGNORED_ID]];
        yield 'Nothing' => ['user_member', 'user_moder_1', []];
        yield 'Oneself' => ['user_member', 'user_member', []];
    }

    /**
     * @param list<string> $expectedIds
     */
    #[DataProvider('provideLinks')]
    public function testColWithAMemberFindsTheRequestThatLinksThem(string $username, string $member, array $expectedIds): void
    {
        $contacts = $this->ok(Request::METHOD_GET, self::CONTACTS . '/with/' . $this->userIdOf($member), [], $username);

        self::assertSame($expectedIds, array_column($contacts, 'id'));
    }

    /**
     * Aucune lecture ne dit à l'auteur qu'on l'a ignoré, ni par l'état ni par la date.
     */
    public function testAnIgnoredRequestLooksPendingToItsAuthor(): void
    {
        $this->getManager()->getConnection()->update('contact', ['updated_at' => '2026-01-09 10:00:00'], ['id' => ContactTestDataSeeder::IGNORED_ID]);

        $sent = $this->ok(Request::METHOD_GET, self::CONTACTS . '/sent?state=ignored', [], 'user_member');
        $with = $this->ok(Request::METHOD_GET, self::CONTACTS . '/with/' . $this->userIdOf('user_admin'), [], 'user_member');
        $item = $this->ok(Request::METHOD_GET, self::IGNORED, [], 'user_member');

        foreach ([$sent[0], $with[0], $item] as $contact) {
            self::assertSame(ContactTestDataSeeder::IGNORED_ID, $contact['id']);
            self::assertSame('asked', $contact['state']);
            self::assertSame($contact['createdAt'], $contact['updatedAt']);
        }

        $received = $this->ok(Request::METHOD_GET, self::IGNORED, [], 'user_admin');
        self::assertSame('ignored', $received['state']);
        self::assertNotSame($received['createdAt'], $received['updatedAt']);
    }

    // ------------------------------------------------------------------ demande

    public function testPostSendsAPendingRequest(): void
    {
        $contact = $this->ok(Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => $this->userIdOf('user_moder')]], 'user_member_1', Response::HTTP_CREATED);

        self::assertSame('asked', $contact['state']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_member_1'), 'username' => 'member1'], $contact['requester']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_moder'), 'username' => 'moder'], $contact['recipient']);
        self::assertSame([$contact['id'], ContactTestDataSeeder::STRANGERS_ID, ContactTestDataSeeder::ACCEPTED_ID], array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_moder'), 'id'));
    }

    public function testPostByAnAuthorNotYetKnownHere(): void
    {
        $contact = $this->ok(Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => $this->userIdOf('user_member_1')]], 'user_admin', Response::HTTP_CREATED);

        self::assertSame(['userAccountId' => $this->userIdOf('user_admin'), 'username' => null], $contact['requester']);
    }

    public static function provideRefusedRequests(): Generator
    {
        yield 'Not a UUID' => ['user_member', 'not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId'];
        yield 'Unused UUID version' => ['user_member', '01890a5d-ac96-774b-bcce-b302099a8057', Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId: This value is not a valid UUID.'];
        yield 'Oneself' => ['user_member', 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY, 'You cannot add yourself to your contacts.'];
        yield 'Unknown member' => ['user_member_1', 'user_moder_1', Response::HTTP_UNPROCESSABLE_ENTITY, 'No member matches this account.'];
        yield 'Already contacts' => ['user_moder', 'user_member', Response::HTTP_CONFLICT, 'This member is already one of your contacts.'];
        yield 'Already requested' => ['user_member_1', 'user_member', Response::HTTP_CONFLICT, 'You have already sent a request to this member.'];
        yield 'Request pending' => ['user_member', 'user_member_1', Response::HTTP_CONFLICT, 'This member has already sent you a request.'];
    }

    #[DataProvider('provideRefusedRequests')]
    public function testPostIsRefused(string $username, string $recipient, int $code, string $message): void
    {
        $recipientId = str_starts_with($recipient, 'user_') ? $this->userIdOf($recipient) : $recipient;

        $this->fails(Request::METHOD_POST, self::CONTACTS, $code, ['json' => ['recipientId' => $recipientId]], $username, $message);
    }

    public function testARefusalIsExplainedInTheRequestedLanguage(): void
    {
        $response = $this->request(Request::METHOD_POST, self::CONTACTS, [
            'headers' => ['Accept-Language' => 'fr-FR,fr;q=0.9'],
            'json' => ['recipientId' => $this->userIdOf('user_member_1')],
        ] + $this->as('user_member'));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());

        self::assertSame('Ce membre vous a déjà envoyé une demande.', $response->toArray(false)['detail'] ?? null);
    }

    // ------------------------------------------------------------------ réponse

    public function testPatchAcceptedByTheRecipientMakesThemContacts(): void
    {
        $contact = $this->patch(self::PENDING, ['state' => 'accepted'], 'user_member');

        self::assertSame('accepted', $contact['state']);
        self::assertSame(
            [ContactTestDataSeeder::PENDING_ID, ContactTestDataSeeder::ACCEPTED_ID],
            array_column($this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_member'), 'id'),
        );
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_member'));
    }

    public function testPatchIgnoredByTheRecipient(): void
    {
        self::assertSame('ignored', $this->patch(self::PENDING, ['state' => 'ignored'], 'user_member')['state']);
    }

    public function testPatchAcceptedAfterHavingIgnoredTheRequest(): void
    {
        self::assertSame([ContactTestDataSeeder::IGNORED_ID], array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received?state=ignored', [], 'user_admin'), 'id'));

        self::assertSame('accepted', $this->patch(self::IGNORED, ['state' => 'accepted'], 'user_admin')['state']);

        self::assertSame([], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received?state=ignored', [], 'user_admin'));
        self::assertSame([ContactTestDataSeeder::IGNORED_ID], array_column($this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_admin'), 'id'));
    }

    public static function provideRefusedAnswers(): Generator
    {
        yield 'By its author' => [self::PENDING, 'user_member_1', 'accepted', Response::HTTP_FORBIDDEN, 'Only the member who received this request can answer it.'];
        yield 'By a stranger' => [self::PENDING, 'user_moder', 'accepted', Response::HTTP_NOT_FOUND, 'Contact not found.'];
        yield 'Already answered' => [self::ACCEPTED, 'user_moder', 'ignored', Response::HTTP_CONFLICT, 'This request has already been answered.'];
        yield 'Ignored twice' => [self::IGNORED, 'user_admin', 'ignored', Response::HTTP_CONFLICT, 'This request has already been answered.'];
        yield 'Not an answer' => [self::PENDING, 'user_member', 'asked', Response::HTTP_UNPROCESSABLE_ENTITY, 'A request is answered with'];
        yield 'Unknown request' => [self::CONTACTS . '/' . self::UNKNOWN_ID, 'user_member', 'accepted', Response::HTTP_NOT_FOUND, 'Contact not found.'];
    }

    #[DataProvider('provideRefusedAnswers')]
    public function testPatchIsRefused(string $url, string $username, string $state, int $code, string $message): void
    {
        $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => $state]], $username, $message);
    }

    // ------------------------------------------------------------------ retrait

    public static function provideRemovals(): Generator
    {
        yield 'Its author withdraws an ignored request' => [self::IGNORED, 'user_member'];
        yield 'Its author withdraws a pending request' => [self::PENDING, 'user_member_1'];
        yield 'The recipient breaks a contact' => [self::ACCEPTED, 'user_moder'];
    }

    #[DataProvider('provideRemovals')]
    public function testDeleteRemovesTheRequest(string $url, string $username): void
    {
        $this->ok(Request::METHOD_DELETE, $url, [], $username, Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_GET, $url, Response::HTTP_NOT_FOUND, [], $username);
    }

    public function testDeleteOfAPendingRequestByItsRecipientIsDenied(): void
    {
        $this->fails(Request::METHOD_DELETE, self::PENDING, Response::HTTP_FORBIDDEN, [], 'user_member', 'Only its author can withdraw a request that has not been accepted.');
    }

    public function testDeleteByAStrangerDoesNotRevealTheRequest(): void
    {
        $this->fails(Request::METHOD_DELETE, self::ACCEPTED, Response::HTTP_NOT_FOUND, [], 'user_member_1');
    }

    // ------------------------------------------------------------------ compte supprimé

    /**
     * Ce que fera le handler de `identity.user.deleted` : toutes les demandes du compte, envoyées
     * comme reçues, disparaissent, et les carnets des autres membres en perdent la ligne.
     */
    public function testADeletedAccountTakesAllItsRequestsAlong(): void
    {
        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $commandBus);
        $commandBus->dispatch(new DeleteMemberContactsCommand($this->userIdOf('user_member')));

        self::assertSame([], $this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_moder'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::CONTACTS . '/sent', [], 'user_member_1'));
        self::assertSame([ContactTestDataSeeder::STRANGERS_ID], array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_moder'), 'id'));
    }

    // ------------------------------------------------------------------ outils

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
    private function patch(string $url, array $payload, string $username): array
    {
        return $this->ok(Request::METHOD_PATCH, $url, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => $payload], $username);
    }

    /**
     * @return array<string, string>
     */
    private function as(?string $username): array
    {
        return null === $username ? [] : ['auth_bearer' => $this->getToken($username)];
    }
}
