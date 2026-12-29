<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Contact;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Application\Contact\UseCase\Command\DeleteMemberContacts\DeleteMemberContactsCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Tests\Presentation\Api\BaseTest;
use DateTimeImmutable;
use DateTimeInterface;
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

    private const string OTHER_ID = '10000000-0000-4000-8000-0000000000ff';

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

        self::assertSame([$this->accepted()], $asRequester);
        self::assertSame([$this->accepted()], $asRecipient);
    }

    /**
     * Le dernier accepté d'abord, pas la dernière demande ; à la même seconde, l'identifiant départage.
     */
    public function testColContactsStartWithTheLastAccepted(): void
    {
        $member = $this->userIdOf('user_member');
        $this->link('10000000-0000-4000-8000-000000000001', $member, self::UNKNOWN_ID, 'accepted', '2025-01-01 10:00:00', '2026-03-01 10:00:00');
        $this->link('10000000-0000-4000-8000-000000000002', $this->userIdOf('user_moder_1'), $member, 'accepted', '2025-01-01 10:00:00', '2026-03-01 10:00:00');
        $this->link('10000000-0000-4000-8000-000000000003', $member, $this->userIdOf('user_member_2'), 'accepted', '2025-06-01 10:00:00', '2025-06-02 10:00:00');

        $expected = [
            '10000000-0000-4000-8000-000000000002',
            '10000000-0000-4000-8000-000000000001',
            ContactTestDataSeeder::ACCEPTED_ID,
            '10000000-0000-4000-8000-000000000003',
        ];

        self::assertSame($expected, array_column($this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_member'), 'id'));
        $this->assertPage(self::CONTACTS, ['page' => '2', 'itemsPerPage' => '3'], [$expected[3]], 4, 2);
    }

    /**
     * La demande la plus récente d'abord, quelle que soit la date de la réponse : une demande ignorée
     * hier ne remonte pas chez son auteur, qui comprendrait.
     */
    public function testColBoxesAreSortedByTheDateOfTheRequest(): void
    {
        $this->getManager()->getConnection()->update('contact', ['updated_at' => '2026-05-01 10:00:00'], ['id' => ContactTestDataSeeder::ACCEPTED_ID]);
        $this->link(self::OTHER_ID, $this->userIdOf('user_member'), $this->userIdOf('user_member_2'), 'ignored', '2025-12-01 10:00:00', '2026-06-01 10:00:00');

        self::assertSame(
            [ContactTestDataSeeder::IGNORED_ID, ContactTestDataSeeder::ACCEPTED_ID, self::OTHER_ID],
            array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/sent', [], 'user_member'), 'id'),
        );
        self::assertSame(
            [ContactTestDataSeeder::STRANGERS_ID, ContactTestDataSeeder::ACCEPTED_ID],
            array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_moder'), 'id'),
        );
    }

    public static function providePages(): Generator
    {
        $both = [ContactTestDataSeeder::IGNORED_ID, ContactTestDataSeeder::ACCEPTED_ID];

        yield 'First page' => [['itemsPerPage' => '1'], [$both[0]], 2];
        yield 'Second page' => [['itemsPerPage' => '1', 'page' => '2'], [$both[1]], 2];
        yield 'After the last page' => [['page' => '2'], [], 1];
        yield 'Largest page number' => [['page' => (string) PHP_INT_MAX, 'itemsPerPage' => '100'], [], 1];
        yield 'Page zero' => [['page' => '0'], $both, 1];
        yield 'Negative values' => [['page' => '-1', 'itemsPerPage' => '-1'], $both, 1];
        yield 'Not numbers' => [['page' => 'abc', 'itemsPerPage' => 'abc'], $both, 1];
        yield 'Lists instead of values' => [['page' => ['2'], 'itemsPerPage' => ['1']], $both, 1];
        yield 'An order nobody offers' => [['order' => ['createdAt' => 'asc']], $both, 1];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expectedIds
     */
    #[DataProvider('providePages')]
    public function testColBoxesArePaginated(array $query, array $expectedIds, int $pages): void
    {
        $this->assertPage(self::CONTACTS . '/sent', $query, $expectedIds, 2, $pages);
    }

    public function testAPageHoldsThirtyRequestsAndNeverMoreThanAHundred(): void
    {
        $this->sentRequests('user_member', 100);

        foreach (['' => 30, '?itemsPerPage=100' => 100, '?itemsPerPage=101' => 100] as $query => $size) {
            self::assertCount($size, $this->ok(Request::METHOD_GET, self::CONTACTS . '/sent' . $query, [], 'user_member'));
        }
    }

    public function testABoxOnlyShowsTheRequestsOfItsMember(): void
    {
        self::assertSame([$this->pending()], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_member'));
        self::assertSame([$this->pending()], $this->ok(Request::METHOD_GET, self::CONTACTS . '/sent', [], 'user_member_1'));

        foreach (['', '/received'] as $box) {
            self::assertSame([], $this->ok(Request::METHOD_GET, self::CONTACTS . $box, [], 'user_member_1'));
        }

        // Un administrateur n'a que son propre carnet.
        self::assertSame([], $this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_admin'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::CONTACTS . '/sent', [], 'user_admin'));
        self::assertSame([ContactTestDataSeeder::IGNORED_ID], array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_admin'), 'id'));
    }

    public static function provideBoxes(): Generator
    {
        yield 'Received' => ['/received', [], [ContactTestDataSeeder::PENDING_ID]];
        yield 'Received and ignored' => ['/received', ['state' => 'ignored'], []];
        yield 'Sent, newest first' => ['/sent', [], [ContactTestDataSeeder::IGNORED_ID, ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'Sent and accepted' => ['/sent', ['state' => 'accepted'], [ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'Sent and pending' => ['/sent', ['state' => 'asked'], [ContactTestDataSeeder::IGNORED_ID]];
        yield 'Received, in one of two states' => ['/received', ['state' => ['asked', 'accepted']], [ContactTestDataSeeder::PENDING_ID]];
        yield 'Sent, the same state twice' => ['/sent', ['state' => ['asked', 'asked']], [ContactTestDataSeeder::IGNORED_ID]];
        yield 'Sent, accepted or ignored' => ['/sent', ['state' => ['accepted', 'ignored']], [ContactTestDataSeeder::IGNORED_ID, ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'Sent, with an unreadable state left out' => ['/sent', ['state' => ['asked', "\xFF"]], [ContactTestDataSeeder::IGNORED_ID]];
        yield 'Sent, with an empty state' => ['/sent', ['state' => ''], [ContactTestDataSeeder::IGNORED_ID, ContactTestDataSeeder::ACCEPTED_ID]];
        yield 'Received, with a blank state left out' => ['/received', ['state' => ['asked', ' ']], [ContactTestDataSeeder::PENDING_ID]];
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

    public static function provideUnknownStates(): Generator
    {
        yield 'Unknown' => ['blocked', 'blocked'];
        yield 'Among others' => [['asked', 'blocked'], 'blocked'];
        yield 'In capitals' => ['ASKED', 'ASKED'];
        yield 'Two in one' => ['asked,accepted', 'asked,accepted'];
        yield 'Markup' => ['<b>', '<b>'];
    }

    /**
     * @param string|list<string> $state
     */
    #[DataProvider('provideUnknownStates')]
    public function testColWithAnUnknownStateIsRefused(string|array $state, string $named): void
    {
        foreach (['/sent', '/received'] as $box) {
            $this->fails(
                Request::METHOD_GET,
                self::CONTACTS . $box,
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ['query' => ['state' => $state]],
                'user_member',
                sprintf('"%s" is not a contact state: use "asked", "accepted" or "ignored".', $named),
            );
        }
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

        self::assertSame($this->pending(), $contact);
        self::assertSame($contact, $this->ok(Request::METHOD_GET, self::CONTACTS . '/' . strtoupper(ContactTestDataSeeder::PENDING_ID), [], $username));
    }

    public function testGetRequestDoesNotExistForTheOthers(): void
    {
        // Le même refus : l'administrateur n'apprend pas que la demande existe.
        $this->fails(Request::METHOD_GET, self::PENDING, Response::HTTP_NOT_FOUND, [], 'user_admin', 'Contact not found.');
        $this->fails(Request::METHOD_GET, self::CONTACTS . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, [], 'user_member', 'Contact not found.');
    }

    public static function provideUnroutedIds(): Generator
    {
        yield 'Not a UUID' => ['abc'];
        yield 'Unused UUID version' => ['01890a5d-ac96-774b-bcce-b302099a8057'];
    }

    #[DataProvider('provideUnroutedIds')]
    public function testAnIdentifierThatIsNotOneDoesNotExist(string $id): void
    {
        foreach ([Request::METHOD_GET, Request::METHOD_PATCH, Request::METHOD_DELETE] as $method) {
            $this->fails($method, self::CONTACTS . '/' . $id, Response::HTTP_NOT_FOUND, [], 'user_member');
        }

        $this->fails(Request::METHOD_GET, self::CONTACTS . '/with/' . $id, Response::HTTP_NOT_FOUND, [], 'user_member');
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
        self::assertSame($contacts, $this->ok(Request::METHOD_GET, self::CONTACTS . '/with/' . strtoupper($this->userIdOf($member)), [], $username));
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

        self::assertSame($contact['createdAt'], $contact['updatedAt']);
        self::assertEqualsWithDelta(time(), new DateTimeImmutable($contact['createdAt'])->getTimestamp(), 5);
        self::assertSame($this->contact($contact['id'], 'asked', ['user_member_1', 'member1'], ['user_moder', 'moder'], $contact['createdAt']), $contact);
        self::assertSame($contact, $this->ok(Request::METHOD_GET, self::CONTACTS . '/' . $contact['id'], [], 'user_moder'));
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_moder'));
        self::assertSame([$contact['id'], ContactTestDataSeeder::STRANGERS_ID, ContactTestDataSeeder::ACCEPTED_ID], array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_moder'), 'id'));
    }

    /**
     * L'auteur, l'état et les dates viennent du service, quoi que dise le corps.
     */
    public function testPostOnlyReadsTheRecipient(): void
    {
        $contact = $this->ok(Request::METHOD_POST, self::CONTACTS, ['json' => [
            'recipientId' => strtoupper($this->userIdOf('user_moder')),
            'requesterId' => $this->userIdOf('user_admin'),
            'requester' => ['userAccountId' => $this->userIdOf('user_admin')],
            'state' => 'accepted',
            'createdAt' => '2020-01-01T10:00:00+00:00',
        ]], 'user_member_1', Response::HTTP_CREATED);

        self::assertSame('asked', $contact['state']);
        self::assertSame($this->userIdOf('user_member_1'), $contact['requester']['userAccountId']);
        self::assertSame($this->userIdOf('user_moder'), $contact['recipient']['userAccountId']);
        self::assertStringStartsNotWith('2020', $contact['createdAt']);
    }

    public function testPostAgainOnceTheRequestIsWithdrawn(): void
    {
        $this->ok(Request::METHOD_DELETE, self::PENDING, [], 'user_member_1', Response::HTTP_NO_CONTENT);

        $contact = $this->ok(Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => $this->userIdOf('user_member')]], 'user_member_1', Response::HTTP_CREATED);

        self::assertNotSame(ContactTestDataSeeder::PENDING_ID, $contact['id']);
        self::assertSame([$contact['id']], array_column($this->ok(Request::METHOD_GET, self::CONTACTS . '/received', [], 'user_member'), 'id'));
    }

    /**
     * Une demande ignorée compte, sinon son auteur apprendrait qu'elle l'est ; une demande acceptée ou
     * reçue, non. En retirer une libère la place.
     */
    public function testPostUpToFiftyUnansweredRequests(): void
    {
        $this->sentRequests('user_member', 48);
        $this->memberKnownHere('user_moder_1', 'moder1');

        $this->ok(Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => $this->userIdOf('user_moder_1')]], 'user_member', Response::HTTP_CREATED);

        $this->memberKnownHere('user_other', 'other');
        $payload = ['json' => ['recipientId' => $this->userIdOf('user_other')]];
        $this->fails(Request::METHOD_POST, self::CONTACTS, Response::HTTP_CONFLICT, $payload, 'user_member', 'You cannot have more than 50 unanswered requests. Withdraw one to send another.');

        $this->ok(Request::METHOD_DELETE, self::IGNORED, [], 'user_member', Response::HTTP_NO_CONTENT);
        $this->ok(Request::METHOD_POST, self::CONTACTS, $payload, 'user_member', Response::HTTP_CREATED);
    }

    public function testPostByAnAuthorNotYetKnownHere(): void
    {
        $contact = $this->ok(Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => $this->userIdOf('user_member_1')]], 'user_admin', Response::HTTP_CREATED);

        self::assertSame(['userAccountId' => $this->userIdOf('user_admin'), 'username' => null], $contact['requester']);
    }

    public static function provideRefusedRequests(): Generator
    {
        yield 'Empty' => ['user_member', '', Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId: This value should not be blank.'];
        yield 'Not a UUID' => ['user_member', 'not-a-uuid', Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId: This value is not a valid UUID.'];
        yield 'The IRI of a member' => ['user_member', '/api/community/members/' . self::UNKNOWN_ID, Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId: This value is not a valid UUID.'];
        yield 'Spaces around' => ['user_member', ' ' . self::UNKNOWN_ID . ' ', Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId: This value is not a valid UUID.'];
        yield 'Control character' => ['user_member', self::UNKNOWN_ID . "\0", Response::HTTP_UNPROCESSABLE_ENTITY, 'A text cannot contain control characters.'];
        yield 'Unused UUID version' => ['user_member', '01890a5d-ac96-774b-bcce-b302099a8057', Response::HTTP_UNPROCESSABLE_ENTITY, 'recipientId: This value is not a valid UUID.'];
        yield 'Oneself' => ['user_member', 'user_member', Response::HTTP_UNPROCESSABLE_ENTITY, 'You cannot add yourself to your contacts.'];
        yield 'Unknown member' => ['user_member_1', 'user_moder_1', Response::HTTP_UNPROCESSABLE_ENTITY, 'No member matches this account.'];
        yield 'Already contacts' => ['user_moder', 'user_member', Response::HTTP_CONFLICT, 'This member is already one of your contacts.'];
        yield 'Already requested' => ['user_member_1', 'user_member', Response::HTTP_CONFLICT, 'You have already sent a request to this member.'];
        yield 'Already requested, and ignored' => ['user_member', 'user_admin', Response::HTTP_CONFLICT, 'You have already sent a request to this member.'];
        yield 'Request pending' => ['user_member', 'user_member_1', Response::HTTP_CONFLICT, 'This member has already sent you a request.'];
    }

    #[DataProvider('provideRefusedRequests')]
    public function testPostIsRefused(string $username, string $recipient, int $code, string $message): void
    {
        $recipientId = str_starts_with($recipient, 'user_') ? $this->userIdOf($recipient) : $recipient;

        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::CONTACTS, $code, ['json' => ['recipientId' => $recipientId]], $username, $message);

        self::assertSame($before, $this->rows());
    }

    public static function provideUnreadableBodies(): Generator
    {
        yield 'Broken JSON' => ['{"recipientId":', Response::HTTP_BAD_REQUEST];
        yield 'Nothing' => ['', Response::HTTP_BAD_REQUEST];
        yield 'Null' => ['{"recipientId": null, "state": null}', Response::HTTP_BAD_REQUEST];
        yield 'A number' => ['{"recipientId": 12, "state": 12}', Response::HTTP_BAD_REQUEST];
        yield 'A list' => ['{"recipientId": ["a"], "state": ["accepted"]}', Response::HTTP_BAD_REQUEST];
        yield 'No field' => ['{}', Response::HTTP_UNPROCESSABLE_ENTITY];
    }

    #[DataProvider('provideUnreadableBodies')]
    public function testAnUnreadableBodyIsRefused(string $body, int $code): void
    {
        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::CONTACTS, $code, ['headers' => ['Content-Type' => 'application/json'], 'body' => $body], 'user_member');
        $this->fails(Request::METHOD_PATCH, self::PENDING, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'body' => $body], 'user_member');

        self::assertSame($before, $this->rows());
    }

    public function testAnotherContentTypeIsRefused(): void
    {
        $this->fails(Request::METHOD_POST, self::CONTACTS, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['headers' => ['Content-Type' => 'application/x-www-form-urlencoded'], 'body' => 'recipientId=' . self::UNKNOWN_ID], 'user_member');
        $this->fails(Request::METHOD_PATCH, self::PENDING, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['json' => ['state' => 'accepted']], 'user_member');
    }

    public static function provideFrenchRefusals(): Generator
    {
        $answer = ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => 'accepted']];

        yield 'Request pending' => [Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => 'user_member_1']], 'user_member', 'Ce membre vous a déjà envoyé une demande.'];
        yield 'Already requested' => [Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => 'user_admin']], 'user_member', 'Vous avez déjà envoyé une demande à ce membre.'];
        yield 'Already contacts' => [Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => 'user_moder']], 'user_member', 'Ce membre fait déjà partie de vos contacts.'];
        yield 'Oneself' => [Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => 'user_member']], 'user_member', 'Vous ne pouvez pas vous ajouter à vos contacts.'];
        yield 'Unknown member' => [Request::METHOD_POST, self::CONTACTS, ['json' => ['recipientId' => 'user_moder_1']], 'user_member', 'Aucun membre ne correspond à ce compte.'];
        yield 'Unknown state' => [Request::METHOD_GET, self::CONTACTS . '/sent?state=x', [], 'user_member', "« x » n'est pas un état de contact : utilisez « asked », « accepted » ou « ignored »."];
        yield 'Unknown request' => [Request::METHOD_GET, self::PENDING, [], 'user_moder', 'Contact introuvable.'];
        yield 'Answered by its author' => [Request::METHOD_PATCH, self::PENDING, $answer, 'user_member_1', 'Seul le membre qui a reçu cette demande peut y répondre.'];
        yield 'Already answered' => [Request::METHOD_PATCH, self::ACCEPTED, $answer, 'user_moder', 'Cette demande a déjà reçu une réponse.'];
        yield 'Not an answer' => [Request::METHOD_PATCH, self::PENDING, ['json' => ['state' => 'asked']] + $answer, 'user_member', 'state: Une demande se traite avec « accepted » ou « ignored ».'];
        yield 'Removed by its recipient' => [Request::METHOD_DELETE, self::PENDING, [], 'user_member', "Seul son auteur peut retirer une demande qui n'a pas été acceptée."];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testARefusalIsExplainedInTheRequestedLanguage(string $method, string $url, array $options, string $username, string $message): void
    {
        if (isset($options['json']['recipientId'])) {
            $options['json']['recipientId'] = $this->userIdOf($options['json']['recipientId']);
        }

        $options['headers'] = ['Accept-Language' => 'fr-FR,fr;q=0.9'] + ($options['headers'] ?? []);

        $response = $this->request($method, $url, $options + $this->as($username));
        self::assertNotNull($response);
        self::assertSame($message, $response->toArray(false)['detail'] ?? null);
    }

    // ------------------------------------------------------------------ réponse

    public function testPatchAcceptedByTheRecipientMakesThemContacts(): void
    {
        // Les autres champs ne s'écrivent pas.
        $contact = $this->patch(self::PENDING, ['state' => 'accepted', 'createdAt' => '2020-01-01T10:00:00+00:00', 'requester' => ['username' => 'x']], 'user_member');

        self::assertEqualsWithDelta(time(), new DateTimeImmutable($contact['updatedAt'])->getTimestamp(), 5);
        self::assertSame(array_replace($this->pending(), ['state' => 'accepted', 'updatedAt' => $contact['updatedAt']]), $contact);
        self::assertSame($contact, $this->ok(Request::METHOD_GET, self::PENDING, [], 'user_member_1'));
        self::assertSame(
            [ContactTestDataSeeder::PENDING_ID, ContactTestDataSeeder::ACCEPTED_ID],
            array_column($this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_member'), 'id'),
        );
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_member'));
    }

    public function testPatchIgnoredByTheRecipient(): void
    {
        self::assertSame('ignored', $this->patch(self::PENDING, ['state' => 'ignored'], 'user_member')['state']);

        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::CONTACTS . '/received/count', [], 'user_member'));
        self::assertSame([$this->accepted()], $this->ok(Request::METHOD_GET, self::CONTACTS, [], 'user_member'));
        self::assertSame($this->pending(), $this->ok(Request::METHOD_GET, self::PENDING, [], 'user_member_1'));
    }

    /**
     * Demander à qui l'on a ignoré : la demande existe déjà, il reste à l'accepter.
     */
    public function testPostToAMemberWhoseRequestWasIgnored(): void
    {
        $this->memberKnownHere('user_admin', 'admin');

        $this->fails(Request::METHOD_POST, self::CONTACTS, Response::HTTP_CONFLICT, ['json' => ['recipientId' => $this->userIdOf('user_member')]], 'user_admin', 'This member has already sent you a request.');
    }

    public static function provideFullMembers(): Generator
    {
        yield 'The recipient' => ['user_member', 'You cannot have more than 200 contacts.'];
        yield 'The author' => ['user_member_1', 'This member already has 200 contacts, the maximum.'];
    }

    #[DataProvider('provideFullMembers')]
    public function testPatchAcceptedUpToTwoHundredContacts(string $full, string $message): void
    {
        $this->contactsUpTo($full, 200);

        $this->fails(Request::METHOD_PATCH, self::PENDING, Response::HTTP_CONFLICT, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => 'accepted']], 'user_member', $message);
        self::assertSame($this->pending(), $this->ok(Request::METHOD_GET, self::PENDING, [], 'user_member'));

        $this->getManager()->getConnection()->delete('contact', ['id' => self::OTHER_ID]);
        self::assertSame('accepted', $this->patch(self::PENDING, ['state' => 'accepted'], 'user_member')['state']);
    }

    public function testAMemberWithTwoHundredContactsStillIgnoresButNoLongerAsks(): void
    {
        $this->contactsUpTo('user_member', 200);
        $this->memberKnownHere('user_moder_1', 'moder1');

        $this->fails(Request::METHOD_POST, self::CONTACTS, Response::HTTP_CONFLICT, ['json' => ['recipientId' => $this->userIdOf('user_moder_1')]], 'user_member', 'You cannot have more than 200 contacts.');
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
        yield 'Not an answer' => [self::PENDING, 'user_member', 'asked', Response::HTTP_UNPROCESSABLE_ENTITY, 'state: A request is answered with "accepted" or "ignored".'];
        yield 'In capitals' => [self::PENDING, 'user_member', 'ACCEPTED', Response::HTTP_UNPROCESSABLE_ENTITY, 'state: A request is answered with "accepted" or "ignored".'];
        yield 'Accepted twice' => [self::ACCEPTED, 'user_moder', 'accepted', Response::HTTP_CONFLICT, 'This request has already been answered.'];
        yield 'Ignored, by its author' => [self::IGNORED, 'user_member', 'accepted', Response::HTTP_FORBIDDEN, 'Only the member who received this request can answer it.'];
        yield 'Accepted, by its author' => [self::ACCEPTED, 'user_member', 'ignored', Response::HTTP_FORBIDDEN, 'Only the member who received this request can answer it.'];
        yield 'By an administrator' => [self::PENDING, 'user_admin', 'accepted', Response::HTTP_NOT_FOUND, 'Contact not found.'];
        yield 'Unknown request' => [self::CONTACTS . '/' . self::UNKNOWN_ID, 'user_member', 'accepted', Response::HTTP_NOT_FOUND, 'Contact not found.'];
    }

    #[DataProvider('provideRefusedAnswers')]
    public function testPatchIsRefused(string $url, string $username, string $state, int $code, string $message): void
    {
        $before = $this->rows();

        $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => $state]], $username, $message);

        self::assertSame($before, $this->rows());
    }

    // ------------------------------------------------------------------ retrait

    public static function provideRemovals(): Generator
    {
        yield 'Its author withdraws an ignored request' => [self::IGNORED, 'user_member'];
        yield 'Its author withdraws a pending request' => [self::PENDING, 'user_member_1'];
        yield 'The recipient breaks a contact' => [self::ACCEPTED, 'user_moder'];
        yield 'The author breaks a contact' => [self::ACCEPTED, 'user_member'];
    }

    #[DataProvider('provideRemovals')]
    public function testDeleteRemovesTheRequest(string $url, string $username): void
    {
        $others = array_values(array_filter($this->rows(), static fn (array $row): bool => !str_ends_with($url, $row['id'])));

        $this->ok(Request::METHOD_DELETE, $url, [], $username, Response::HTTP_NO_CONTENT);

        self::assertSame($others, $this->rows());
        $this->fails(Request::METHOD_GET, $url, Response::HTTP_NOT_FOUND, [], $username, 'Contact not found.');
        $this->fails(Request::METHOD_DELETE, $url, Response::HTTP_NOT_FOUND, [], $username, 'Contact not found.');
    }

    public static function provideRefusedRemovals(): Generator
    {
        $denied = 'Only its author can withdraw a request that has not been accepted.';

        yield 'Pending, by its recipient' => [self::PENDING, 'user_member', Response::HTTP_FORBIDDEN, $denied];
        yield 'Ignored, by its recipient' => [self::IGNORED, 'user_admin', Response::HTTP_FORBIDDEN, $denied];
        yield 'By a stranger' => [self::ACCEPTED, 'user_member_1', Response::HTTP_NOT_FOUND, 'Contact not found.'];
        yield 'By an administrator' => [self::ACCEPTED, 'user_admin', Response::HTTP_NOT_FOUND, 'Contact not found.'];
    }

    #[DataProvider('provideRefusedRemovals')]
    public function testDeleteIsRefused(string $url, string $username, int $code, string $message): void
    {
        $before = $this->rows();

        $this->fails(Request::METHOD_DELETE, $url, $code, [], $username, $message);

        self::assertSame($before, $this->rows());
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

    /**
     * Son jeton survit à son compte : la demande arriverait après le ménage, et resterait.
     */
    public function testPostByADeletedAccountIsRefused(): void
    {
        $this->getManager()->getConnection()->update('member', ['status' => 'deleted'], ['user_account_id' => $this->userIdOf('user_member_1')]);
        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::CONTACTS, Response::HTTP_FORBIDDEN, ['json' => ['recipientId' => $this->userIdOf('user_moder')]], 'user_member_1', 'This account has been deleted.');

        self::assertSame($before, $this->rows());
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
            self::assertSame($message, $response->toArray(false)['detail'] ?? null);
        }
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string>         $expectedIds
     */
    private function assertPage(string $url, array $query, array $expectedIds, int $items, int $pages): void
    {
        $response = $this->request(Request::METHOD_GET, $url, ['query' => $query] + $this->as('user_member'));

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame($expectedIds, array_column($response->toArray(), 'id'));
        self::assertSame((string) $items, $response->getHeaders()['x-total-count'][0]);
        self::assertSame((string) $pages, $response->getHeaders()['x-total-pages'][0]);
    }

    /**
     * @return array<string, mixed>
     */
    private function accepted(): array
    {
        return $this->contact(ContactTestDataSeeder::ACCEPTED_ID, 'accepted', ['user_member', 'member'], ['user_moder', 'moder'], $this->date('2026-01-01 10:00:00'));
    }

    /**
     * @return array<string, mixed>
     */
    private function pending(): array
    {
        return $this->contact(ContactTestDataSeeder::PENDING_ID, 'asked', ['user_member_1', 'member1'], ['user_member', 'member'], $this->date('2026-01-02 10:00:00'));
    }

    /**
     * @param array{string, string} $requester utilisateur de test et pseudo
     * @param array{string, string} $recipient
     *
     * @return array<string, mixed>
     */
    private function contact(string $id, string $state, array $requester, array $recipient, string $date): array
    {
        return [
            'id' => $id,
            'state' => $state,
            'requester' => ['userAccountId' => $this->userIdOf($requester[0]), 'username' => $requester[1]],
            'recipient' => ['userAccountId' => $this->userIdOf($recipient[0]), 'username' => $recipient[1]],
            'createdAt' => $date,
            'updatedAt' => $date,
        ];
    }

    private function date(string $date): string
    {
        return new DateTimeImmutable($date)->format(DateTimeInterface::ATOM);
    }

    /**
     * Toutes les demandes, telles qu'elles sont en base.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getManager()->getConnection()->fetchAllAssociative('SELECT * FROM contact ORDER BY id');
    }

    private function link(string $id, string $requesterId, string $recipientId, string $status, string $createdAt, string $updatedAt): void
    {
        $this->getManager()->getConnection()->insert('contact', [
            'id' => $id,
            'requester_id' => $requesterId,
            'recipient_id' => $recipientId,
            'status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);
    }

    /**
     * Des demandes sans réponse vers autant d'inconnus, une sur deux ignorée.
     */
    private function sentRequests(string $username, int $count): void
    {
        for ($i = 1; $i <= $count; ++$i) {
            $this->link($this->userIdOf('sent_' . $i), $this->userIdOf($username), $this->userIdOf('stranger_' . $i), 0 === $i % 2 ? 'asked' : 'ignored', '2025-01-01 10:00:00', '2025-01-01 10:00:00');
        }
    }

    /**
     * Autant de contacts que demandé, ceux du jeu de données compris, envoyés comme reçus ; l'un d'eux
     * est `OTHER_ID`.
     */
    private function contactsUpTo(string $username, int $total): void
    {
        $missing = $total - count($this->ok(Request::METHOD_GET, self::CONTACTS, [], $username));

        for ($i = 1; $i <= $missing; ++$i) {
            $sides = [$this->userIdOf($username), $this->userIdOf('stranger_' . $i)];
            [$requester, $recipient] = 0 === $i % 2 ? $sides : array_reverse($sides);
            $this->link(1 === $i ? self::OTHER_ID : $this->userIdOf('contact_' . $i), $requester, $recipient, 'accepted', '2025-01-01 10:00:00', '2025-01-01 10:00:00');
        }
    }

    private function memberKnownHere(string $username, string $pseudo): void
    {
        $this->getManager()->getConnection()->insert('member', [
            'user_account_id' => $this->userIdOf($username),
            'username' => $pseudo,
            'username_as_of' => '2026-01-01 10:00:00',
            'status' => 'active',
            'profile' => '{}',
            'userbar_name' => null,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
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
