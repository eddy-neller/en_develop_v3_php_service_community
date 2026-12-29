<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Mailbox;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\UseCase\Command\ForgetMailboxMember\ForgetMailboxMemberCommand;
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
 * Contrat de `/api/users/me/messages_*` de l'API en_develop_v2, aux écarts près que décrivent
 * `MailboxReceivedMessageResource` et `MailboxSentMessageResource`. Jeu de données :
 * `MailboxTestDataSeeder`.
 *
 * `user_member` a écrit à `user_moder` et `user_member_1` ; il a reçu la réponse de `user_moder`, et
 * un vieux message d'un compte supprimé depuis.
 */
final class MailboxTest extends BaseTest
{
    private const string RECEIVED = self::URL_API . 'community/mailbox/received';

    private const string SENT = self::URL_API . 'community/mailbox/sent';

    private const string COUNT = self::RECEIVED . '/count';

    private const string MODERATE = self::RECEIVED . '/moderate';

    private const string MEMBER_REPLY = self::RECEIVED . '/' . MailboxTestDataSeeder::MEMBER_REPLY_ID;

    private const string MEMBER_OLD = self::RECEIVED . '/' . MailboxTestDataSeeder::MEMBER_OLD_ID;

    private const string HELLO = self::SENT . '/' . MailboxTestDataSeeder::HELLO_ID;

    private const string UNKNOWN_ID = '550e8400-e29b-41d4-a716-446655440099';

    private const string OTHER_ID = '10000000-0000-4000-8000-0000000000ff';

    private const string MERGE_PATCH = 'application/merge-patch+json';

    protected function seedTestData(): void
    {
        $messages = self::getContainer()->get(MessageRepositoryInterface::class);
        $copies = self::getContainer()->get(ReceivedMessageRepositoryInterface::class);

        if (!$messages instanceof MessageRepositoryInterface || !$copies instanceof ReceivedMessageRepositoryInterface) {
            throw new RuntimeException('Mailbox test data services not found.');
        }

        $userIds = [];
        foreach (['user_admin', 'user_moder', 'user_moder_1', 'user_member', 'user_member_1'] as $username) {
            $userIds[$username] = $this->userIdOf($username);
        }

        new MailboxTestDataSeeder($messages, $copies, $this->getManager()->getConnection())->seed($userIds);
        $this->getManager()->clear();
    }

    // ------------------------------------------------------------------ accès

    public static function provideEndpoints(): Generator
    {
        yield 'received' => [Request::METHOD_GET, self::RECEIVED];
        yield 'received item' => [Request::METHOD_GET, self::MEMBER_REPLY];
        yield 'count' => [Request::METHOD_GET, self::COUNT];
        yield 'mark' => [Request::METHOD_PATCH, self::MEMBER_REPLY, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => 'read']]];
        yield 'delete' => [Request::METHOD_DELETE, self::MEMBER_REPLY];
        yield 'moderate' => [Request::METHOD_POST, self::MODERATE, ['json' => ['state' => 'read', 'messages' => [MailboxTestDataSeeder::MEMBER_REPLY_ID]]]];
        yield 'sent' => [Request::METHOD_GET, self::SENT];
        yield 'sent item' => [Request::METHOD_GET, self::HELLO];
        yield 'send' => [Request::METHOD_POST, self::SENT, ['json' => ['recipientIds' => [self::UNKNOWN_ID], 'subject' => 'Hello there', 'body' => 'How are you?']]];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideEndpoints')]
    public function testEveryEndpointRequiresAnAccount(string $method, string $url, array $options = []): void
    {
        $this->fails($method, $url, Response::HTTP_UNAUTHORIZED, $options);
    }

    // ------------------------------------------------------------------ boîte de réception

    public function testColReceivedListsTheMailboxNewestFirst(): void
    {
        $response = $this->request(Request::METHOD_GET, self::RECEIVED, $this->as('user_member'));
        self::assertNotNull($response);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $messages = $response->toArray();

        // Le plus ancien n'a pas de `sender` : son auteur est parti.
        self::assertSame([$this->old(), $this->reply()], $messages);
        self::assertSame('2', $response->getHeaders()['x-total-count'][0]);
        self::assertSame('1', $response->getHeaders()['x-total-pages'][0]);
    }

    /**
     * L'arrivée dans la boîte trie, pas le dernier changement d'état ; à la même seconde,
     * l'identifiant départage.
     */
    public function testColReceivedIsSortedByArrival(): void
    {
        $this->patch(self::MEMBER_REPLY, ['state' => 'read'], 'user_member');
        $this->receivedMessages('user_member', 2, 'unread', '2026-01-02 10:00:00');
        $ties = [MailboxTestDataSeeder::MEMBER_REPLY_ID, $this->userIdOf('copy_unread_1'), $this->userIdOf('copy_unread_2')];
        rsort($ties);

        self::assertSame(
            [MailboxTestDataSeeder::MEMBER_OLD_ID, ...$ties],
            array_column($this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member'), 'id'),
        );
    }

    public static function providePages(): Generator
    {
        $both = [MailboxTestDataSeeder::MEMBER_OLD_ID, MailboxTestDataSeeder::MEMBER_REPLY_ID];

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
    public function testColReceivedIsPaginated(array $query, array $expectedIds, int $pages): void
    {
        $this->assertPage(self::RECEIVED, $query, $expectedIds, 2, $pages);
    }

    public function testAPageHoldsThirtyMessagesAndNeverMoreThanAHundred(): void
    {
        $this->receivedMessages('user_member', 101, 'read');

        foreach (['' => 30, '?itemsPerPage=100' => 100, '?itemsPerPage=101' => 100] as $query => $size) {
            self::assertCount($size, $this->ok(Request::METHOD_GET, self::RECEIVED . $query, [], 'user_member'));
        }
    }

    public function testAMailboxOnlyShowsTheMessagesOfItsMember(): void
    {
        self::assertSame([MailboxTestDataSeeder::MODER_HELLO_ID], array_column($this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_moder'), 'id'));
        self::assertSame([MailboxTestDataSeeder::MEMBER1_HELLO_ID], array_column($this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member_1'), 'id'));

        // Un administrateur n'a que sa propre messagerie.
        self::assertSame([], $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_admin'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::SENT, [], 'user_admin'));
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::COUNT, [], 'user_admin'));
    }

    public static function provideStates(): Generator
    {
        $reply = MailboxTestDataSeeder::MEMBER_REPLY_ID;
        $old = MailboxTestDataSeeder::MEMBER_OLD_ID;

        yield 'Unread' => ['unread', [$reply]];
        yield 'Read' => ['read', []];
        yield 'Archived' => ['archived', [$old]];
        yield 'Deleted' => ['deleted', []];
        // Le message archivé n'est pas dans la boîte de réception.
        yield 'The inbox' => [['unread', 'read'], [$reply]];
        yield 'Two states' => [['unread', 'archived'], [$old, $reply]];
        yield 'The same state twice' => [['unread', 'unread'], [$reply]];
        yield 'With an unreadable one' => [['unread', "\xFF"], [$reply]];
    }

    /**
     * @param string|list<string> $state
     * @param list<string>        $expectedIds
     */
    #[DataProvider('provideStates')]
    public function testTheMailboxAndItsCountAreFilteredByState(string|array $state, array $expectedIds): void
    {
        $this->assertPage(self::RECEIVED, ['state' => $state], $expectedIds, count($expectedIds), [] === $expectedIds ? 0 : 1);
        self::assertSame(['count' => count($expectedIds)], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => $state]], 'user_member'));
    }

    public static function provideUnknownStates(): Generator
    {
        yield 'Unknown' => ['spam'];
        yield 'In capitals' => ['UNREAD'];
        yield 'Two in one' => ['unread,read'];
    }

    #[DataProvider('provideUnknownStates')]
    public function testAnUnknownStateIsRefused(string $state): void
    {
        $message = sprintf('"%s" is not a message state: use "unread", "read", "archived" or "deleted".', $state);

        foreach ([self::RECEIVED, self::COUNT] as $url) {
            $this->fails(Request::METHOD_GET, $url, Response::HTTP_UNPROCESSABLE_ENTITY, ['query' => ['state' => $state]], 'user_member', $message);
            $this->fails(Request::METHOD_GET, $url, Response::HTTP_UNPROCESSABLE_ENTITY, ['query' => ['state' => ['unread', $state]]], 'user_member', $message);
        }
    }

    public function testCountGivesTheBadgeOfNewMessages(): void
    {
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, [], 'user_member'));
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'archived']], 'user_member'));
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'read']], 'user_member'));
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_moder'));
    }

    public static function provideIgnoredStates(): Generator
    {
        // L'erreur qui citerait un texte illisible ne s'écrirait pas en JSON.
        yield 'Unreadable' => ["\xFF"];
        yield 'Empty' => [''];
        yield 'Blank' => [' '];
    }

    #[DataProvider('provideIgnoredStates')]
    public function testAnUnreadableOrEmptyStateIsIgnored(string $state): void
    {
        $ignored = ['query' => ['state' => $state]];

        foreach ([self::RECEIVED, self::COUNT] as $url) {
            self::assertSame(
                $this->ok(Request::METHOD_GET, $url, [], 'user_member'),
                $this->ok(Request::METHOD_GET, $url, $ignored, 'user_member'),
            );
        }
    }

    public function testGetReceivedDoesNotMarkItRead(): void
    {
        self::assertSame($this->reply(), $this->ok(Request::METHOD_GET, self::MEMBER_REPLY, [], 'user_member'));
        self::assertSame($this->reply(), $this->ok(Request::METHOD_GET, self::RECEIVED . '/' . strtoupper(MailboxTestDataSeeder::MEMBER_REPLY_ID), [], 'user_member'));
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
    }

    public function testGetReceivedFromADeletedAccountHasNoSender(): void
    {
        self::assertSame($this->old(), $this->ok(Request::METHOD_GET, self::MEMBER_OLD, [], 'user_member'));
    }

    public function testGetReceivedDoesNotExistForTheOthers(): void
    {
        $this->fails(Request::METHOD_GET, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_moder', 'Message not found.');
        $this->fails(Request::METHOD_GET, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_admin', 'Message not found.');
        $this->fails(Request::METHOD_GET, self::RECEIVED . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, [], 'user_member', 'Message not found.');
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
            $this->fails($method, self::RECEIVED . '/' . $id, Response::HTTP_NOT_FOUND, [], 'user_member');
        }

        $this->fails(Request::METHOD_GET, self::SENT . '/' . $id, Response::HTTP_NOT_FOUND, [], 'user_member');
    }

    /**
     * Tous les états se choisissent, dans un sens comme dans l'autre ; le reste ne s'écrit pas.
     */
    public function testPatchMarksTheMessage(): void
    {
        foreach (['read', 'archived', 'deleted', 'unread'] as $state) {
            $message = $this->patch(self::MEMBER_REPLY, ['state' => $state, 'subject' => 'Changed', 'createdAt' => '2020-01-01T10:00:00+00:00'], 'user_member');

            self::assertEqualsWithDelta(time(), new DateTimeImmutable($message['updatedAt'])->getTimestamp(), 5);
            self::assertSame(array_replace($this->reply(), ['state' => $state, 'updatedAt' => $message['updatedAt']]), $message);
            self::assertSame($message, $this->ok(Request::METHOD_GET, self::MEMBER_REPLY, [], 'user_member'));
            self::assertSame(['count' => 'unread' === $state ? 1 : 0], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
        }
    }

    public function testPatchWithTheSameStateKeepsTheDate(): void
    {
        self::assertSame($this->reply(), $this->patch(self::MEMBER_REPLY, ['state' => 'unread'], 'user_member'));
    }

    /**
     * La copie d'un destinataire n'est ni celle des autres, ni le message de l'auteur.
     */
    public function testPatchOnlyTouchesTheCopyOfTheMember(): void
    {
        $this->patch(self::RECEIVED . '/' . MailboxTestDataSeeder::MODER_HELLO_ID, ['state' => 'deleted'], 'user_moder');

        self::assertSame('unread', $this->ok(Request::METHOD_GET, self::RECEIVED . '/' . MailboxTestDataSeeder::MEMBER1_HELLO_ID, [], 'user_member_1')['state']);
        self::assertSame($this->hello(), $this->ok(Request::METHOD_GET, self::HELLO, [], 'user_member'));
    }

    public static function provideRefusedMarks(): Generator
    {
        yield 'Unknown state' => [self::MEMBER_REPLY, 'user_member', 'spam', Response::HTTP_UNPROCESSABLE_ENTITY, 'state: The state must be one of: unread, read, archived, deleted.'];
        yield 'In capitals' => [self::MEMBER_REPLY, 'user_member', 'READ', Response::HTTP_UNPROCESSABLE_ENTITY, 'state: The state must be one of: unread, read, archived, deleted.'];
        yield 'By its author, on the copy' => [self::RECEIVED . '/' . MailboxTestDataSeeder::MODER_HELLO_ID, 'user_member', 'unread', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'By an administrator' => [self::MEMBER_REPLY, 'user_admin', 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'Another mailbox' => [self::MEMBER_REPLY, 'user_moder', 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'Unknown message' => [self::RECEIVED . '/' . self::UNKNOWN_ID, 'user_member', 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
    }

    #[DataProvider('provideRefusedMarks')]
    public function testPatchIsRefused(string $url, string $username, string $state, int $code, string $message): void
    {
        $before = $this->rows();

        $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => $state]], $username, $message);

        self::assertSame($before, $this->rows());
    }

    public function testDeleteRemovesTheCopyOnly(): void
    {
        $this->ok(Request::METHOD_DELETE, self::MEMBER_REPLY, [], 'user_member', Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_GET, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_member', 'Message not found.');
        $this->fails(Request::METHOD_DELETE, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_member', 'Message not found.');
        self::assertSame([MailboxTestDataSeeder::MEMBER_OLD_ID], array_column($this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member'), 'id'));
        self::assertSame([MailboxTestDataSeeder::REPLY_ID], array_column($this->ok(Request::METHOD_GET, self::SENT, [], 'user_moder'), 'id'), 'Son auteur le retrouve dans ses envois.');
    }

    /**
     * Sans auteur ni copie, plus personne ne peut lire le message : il part avec la dernière copie.
     */
    public function testDeleteOfTheLastCopyOfAMessageWithoutSenderRemovesTheMessage(): void
    {
        $this->ok(Request::METHOD_DELETE, self::MEMBER_OLD, [], 'user_member', Response::HTTP_NO_CONTENT);

        self::assertSame([MailboxTestDataSeeder::HELLO_ID, MailboxTestDataSeeder::REPLY_ID], array_column($this->rows()['messages'], 'id'));
    }

    public function testDeleteFromAnotherMailboxDoesNotRevealTheMessage(): void
    {
        $before = $this->rows();

        foreach (['user_moder', 'user_admin'] as $username) {
            $this->fails(Request::METHOD_DELETE, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], $username, 'Message not found.');
        }

        self::assertSame($before, $this->rows());
    }

    public function testASentMessageIsNeitherChangedNorDeleted(): void
    {
        foreach ([Request::METHOD_PATCH, Request::METHOD_DELETE] as $method) {
            $this->fails($method, self::HELLO, Response::HTTP_METHOD_NOT_ALLOWED, [], 'user_member');
        }
    }

    // ------------------------------------------------------------------ traitement par lot

    public function testModerateMovesTheWholeBatch(): void
    {
        $ids = [MailboxTestDataSeeder::MEMBER_REPLY_ID, MailboxTestDataSeeder::MEMBER_OLD_ID];

        $result = $this->ok(Request::METHOD_POST, self::MODERATE, ['json' => ['state' => 'deleted', 'messages' => $ids]], 'user_member');

        self::assertSame(['count' => 2, 'processedIds' => $ids], $result);
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'deleted']], 'user_member'));
    }

    public function testModerateUpToThirtyMessages(): void
    {
        $this->receivedMessages('user_member', 31, 'unread');
        $ids = array_map(fn (int $i): string => $this->userIdOf('copy_unread_' . $i), range(1, 31));
        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::MODERATE, Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => ['state' => 'read', 'messages' => $ids]], 'user_member', 'You cannot select more than 30 messages at once.');
        self::assertSame($before, $this->rows());

        $thirty = array_slice($ids, 0, 30);
        self::assertSame(['count' => 30, 'processedIds' => $thirty], $this->ok(Request::METHOD_POST, self::MODERATE, ['json' => ['state' => 'read', 'messages' => $thirty]], 'user_member'));
        self::assertSame(['count' => 30], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'read']], 'user_member'));
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
    }

    /**
     * Un message déjà dans l'état visé compte parmi les traités, sans changer de date.
     */
    public function testModerateKeepsTheDateOfAMessageAlreadyInTheState(): void
    {
        $result = $this->ok(Request::METHOD_POST, self::MODERATE, ['json' => ['state' => 'archived', 'messages' => [strtoupper(MailboxTestDataSeeder::MEMBER_OLD_ID)]]], 'user_member');

        self::assertSame(['count' => 1, 'processedIds' => [MailboxTestDataSeeder::MEMBER_OLD_ID]], $result);
        self::assertSame($this->old(), $this->ok(Request::METHOD_GET, self::MEMBER_OLD, [], 'user_member'));
    }

    public static function provideRefusedBatches(): Generator
    {
        yield 'Another mailbox in it' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID, MailboxTestDataSeeder::MODER_HELLO_ID], 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'An unknown message in it' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID, self::UNKNOWN_ID], 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'Twice the same, in capitals' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID, strtoupper(MailboxTestDataSeeder::MEMBER_REPLY_ID)], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'Each message can only be selected once.'];
        yield 'Empty' => [[], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'Select at least one message.'];
        yield 'Twice the same' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID, MailboxTestDataSeeder::MEMBER_REPLY_ID], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'Each message can only be selected once.'];
        yield 'Not a UUID' => [['not-a-uuid'], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'messages[0]: This value is not a valid UUID.'];
        yield 'Unused UUID version' => [['01890a5d-ac96-774b-bcce-b302099a8057'], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'messages[0]: This value is not a valid UUID.'];
        yield 'Unknown state' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID], 'spam', Response::HTTP_UNPROCESSABLE_ENTITY, 'state: The state must be one of: unread, read, archived, deleted.'];
    }

    /**
     * @param list<string> $ids
     */
    #[DataProvider('provideRefusedBatches')]
    public function testModerateIsRefusedAsAWhole(array $ids, string $state, int $code, string $message): void
    {
        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::MODERATE, $code, ['json' => ['state' => $state, 'messages' => $ids]], 'user_member', $message);

        self::assertSame($before, $this->rows());
    }

    public static function provideUnreadableBodies(): Generator
    {
        yield 'Broken JSON' => ['{"state":', Response::HTTP_BAD_REQUEST];
        yield 'Nothing' => ['', Response::HTTP_BAD_REQUEST];
        yield 'Null' => ['{"state": null, "messages": null, "recipientIds": null}', Response::HTTP_BAD_REQUEST];
        yield 'Numbers' => ['{"state": 1, "messages": 1, "recipientIds": 1}', Response::HTTP_BAD_REQUEST];
        yield 'Lists of lists' => ['{"state": ["read"], "subject": ["a"], "messages": [["a"]]}', Response::HTTP_BAD_REQUEST];
        yield 'No field' => ['{}', Response::HTTP_UNPROCESSABLE_ENTITY];
    }

    #[DataProvider('provideUnreadableBodies')]
    public function testAnUnreadableBodyIsRefused(string $body, int $code): void
    {
        $before = $this->rows();
        $json = ['headers' => ['Content-Type' => 'application/json'], 'body' => $body];

        $this->fails(Request::METHOD_POST, self::SENT, $code, $json, 'user_member');
        $this->fails(Request::METHOD_POST, self::MODERATE, $code, $json, 'user_member');
        $this->fails(Request::METHOD_PATCH, self::MEMBER_REPLY, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'body' => $body], 'user_member');

        self::assertSame($before, $this->rows());
    }

    public function testAnotherContentTypeIsRefused(): void
    {
        $form = ['headers' => ['Content-Type' => 'application/x-www-form-urlencoded'], 'body' => 'state=read'];

        $this->fails(Request::METHOD_POST, self::SENT, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, $form, 'user_member');
        $this->fails(Request::METHOD_POST, self::MODERATE, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, $form, 'user_member');
        $this->fails(Request::METHOD_PATCH, self::MEMBER_REPLY, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, ['json' => ['state' => 'read']], 'user_member');
    }

    // ------------------------------------------------------------------ envois

    public function testColSentListsTheMessagesOfTheMemberWithTheirRecipients(): void
    {
        // Rien ne dit si un destinataire l'a lu.
        self::assertSame([$this->hello()], $this->ok(Request::METHOD_GET, self::SENT, [], 'user_member'));
        self::assertSame([MailboxTestDataSeeder::REPLY_ID], array_column($this->ok(Request::METHOD_GET, self::SENT, [], 'user_moder'), 'id'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::SENT, [], 'user_member_1'));
    }

    public function testColSentIsSortedAndPaginated(): void
    {
        $this->sentMessage(self::OTHER_ID, 'user_member', '2026-01-01 10:00:00');
        $this->sentMessage(self::UNKNOWN_ID, 'user_member', '2025-01-01 10:00:00');
        $expected = [MailboxTestDataSeeder::HELLO_ID, self::OTHER_ID, self::UNKNOWN_ID];

        $this->assertPage(self::SENT, [], $expected, 3, 1);
        $this->assertPage(self::SENT, ['itemsPerPage' => '2'], array_slice($expected, 0, 2), 3, 2);
        $this->assertPage(self::SENT, ['itemsPerPage' => '2', 'page' => '2'], [self::UNKNOWN_ID], 3, 2);
        $this->assertPage(self::SENT, ['page' => (string) PHP_INT_MAX, 'itemsPerPage' => '100'], [], 3, 1);
    }

    /**
     * Le destinataire parti reste dans les envois, sans son pseudo.
     */
    public function testARecipientWhoseAccountIsDeletedLosesItsUsername(): void
    {
        $this->deleteAccount('user_moder');

        $expected = $this->hello();
        $expected['recipients'][0]['username'] = null;

        self::assertSame($expected, $this->ok(Request::METHOD_GET, self::HELLO, [], 'user_member'));
    }

    public function testGetSentIsForItsSenderOnly(): void
    {
        self::assertSame($this->hello(), $this->ok(Request::METHOD_GET, self::HELLO, [], 'user_member'));
        self::assertSame($this->hello(), $this->ok(Request::METHOD_GET, self::SENT . '/' . strtoupper(MailboxTestDataSeeder::HELLO_ID), [], 'user_member'));

        // Ni un destinataire, ni un administrateur ; ni personne quand l'auteur est parti.
        foreach (['user_moder', 'user_admin'] as $username) {
            $this->fails(Request::METHOD_GET, self::HELLO, Response::HTTP_NOT_FOUND, [], $username, 'Message not found.');
        }

        $this->fails(Request::METHOD_GET, self::SENT . '/' . MailboxTestDataSeeder::OLD_ID, Response::HTTP_NOT_FOUND, [], 'user_member', 'Message not found.');
    }

    public function testPostSendsAnUnreadCopyToEachRecipient(): void
    {
        $sent = $this->ok(Request::METHOD_POST, self::SENT, ['json' => [
            'recipientIds' => [$this->userIdOf('user_member'), $this->userIdOf('user_moder')],
            'subject' => 'Saturday',
            'body' => 'See you on Saturday?',
        ]], 'user_member_1', Response::HTTP_CREATED);

        self::assertEqualsWithDelta(time(), new DateTimeImmutable($sent['createdAt'])->getTimestamp(), 5);
        self::assertSame([
            'id' => $sent['id'],
            'subject' => 'Saturday',
            'body' => 'See you on Saturday?',
            'recipients' => [$this->memberOf('user_member', 'member'), $this->memberOf('user_moder', 'moder')],
            'createdAt' => $sent['createdAt'],
        ], $sent);
        self::assertSame([$sent], $this->ok(Request::METHOD_GET, self::SENT, [], 'user_member_1'));

        $received = $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_moder');
        self::assertSame([
            'id' => $received[0]['id'],
            'state' => 'unread',
            'subject' => 'Saturday',
            'body' => 'See you on Saturday?',
            'sender' => $this->memberOf('user_member_1', 'member1'),
            'createdAt' => $sent['createdAt'],
            'updatedAt' => $sent['createdAt'],
        ], $received[0]);
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
    }

    /**
     * L'auteur et la date viennent du service, quoi que dise le corps.
     */
    public function testPostOnlyReadsTheRecipientsTheSubjectAndTheBody(): void
    {
        $sent = $this->ok(Request::METHOD_POST, self::SENT, ['json' => [
            'recipientIds' => [strtoupper($this->userIdOf('user_member'))],
            'subject' => 'Saturday',
            'body' => 'See you on Saturday?',
            'senderId' => $this->userIdOf('user_admin'),
            'state' => 'archived',
            'createdAt' => '2020-01-01T10:00:00+00:00',
        ]], 'user_member_1', Response::HTTP_CREATED);

        self::assertStringStartsNotWith('2020', $sent['createdAt']);
        self::assertSame([$this->memberOf('user_member', 'member')], $sent['recipients']);

        $received = $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member')[0];
        self::assertSame('unread', $received['state']);
        self::assertSame($this->memberOf('user_member_1', 'member1'), $received['sender']);
    }

    /**
     * Le membre qui vient de s'inscrire écrit avant que son inscription soit arrivée par le bus.
     */
    public function testPostByAnAuthorNotYetKnownHere(): void
    {
        $this->ok(Request::METHOD_POST, self::SENT, ['json' => ['recipientIds' => [$this->userIdOf('user_member')], 'subject' => 'Saturday', 'body' => 'See you?']], 'user_admin', Response::HTTP_CREATED);

        self::assertSame($this->memberOf('user_admin', null), $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member')[0]['sender']);
    }

    public static function provideTexts(): Generator
    {
        yield 'Shortest, with spaces around' => [' abcde ', "\nabcde ", 'abcde', 'abcde'];
        // Deux octets par caractère : les bornes comptent des caractères, en base aussi.
        yield 'Longest, with accents' => [str_repeat('é', 80), str_repeat('é', 1000), str_repeat('é', 80), str_repeat('é', 1000)];
        yield 'Several lines, markup and emoji' => ['<b>Hello</b>', "Line one\r\n\tLine <i>two</i> 👋", '<b>Hello</b>', "Line one\r\n\tLine <i>two</i> 👋"];
    }

    #[DataProvider('provideTexts')]
    public function testPostKeepsTheTextAsWritten(string $subject, string $body, string $keptSubject, string $keptBody): void
    {
        $sent = $this->ok(Request::METHOD_POST, self::SENT, ['json' => ['recipientIds' => [$this->userIdOf('user_member')], 'subject' => $subject, 'body' => $body]], 'user_member_1', Response::HTTP_CREATED);
        $received = $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member')[0];

        foreach ([$sent, $received] as $message) {
            self::assertSame($keptSubject, $message['subject']);
            self::assertSame($keptBody, $message['body']);
        }
    }

    public function testPostToEightMembers(): void
    {
        $recipientIds = [];

        for ($i = 1; $i <= 9; ++$i) {
            $this->memberKnownHere('known_' . $i, 'known' . $i);
            $recipientIds[] = $this->userIdOf('known_' . $i);
        }

        $payload = ['subject' => 'Saturday', 'body' => 'See you?'];
        $this->fails(Request::METHOD_POST, self::SENT, Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => ['recipientIds' => $recipientIds] + $payload], 'user_member', 'A message cannot have more than 8 recipients.');

        $sent = $this->ok(Request::METHOD_POST, self::SENT, ['json' => ['recipientIds' => array_slice($recipientIds, 0, 8)] + $payload], 'user_member', Response::HTTP_CREATED);
        self::assertSame(array_slice($recipientIds, 0, 8), array_column($sent['recipients'], 'userAccountId'));
    }

    public static function provideMailboxLimits(): Generator
    {
        yield 'Unread' => ['unread', 80, '"member1" already has 80 unread messages.'];
        // La corbeille compte.
        yield 'All of them' => ['deleted', 2000, 'The mailbox of "member1" is full (2000 messages).'];
    }

    #[DataProvider('provideMailboxLimits')]
    public function testAFullMailboxRefusesTheMessageForEveryRecipient(string $state, int $limit, string $message): void
    {
        // Le jeu de données y a déjà mis un message non lu ; l'envoi accepté prend la dernière place.
        $this->receivedMessages('user_member_1', $limit - 2, $state);
        $payload = ['json' => ['recipientIds' => [$this->userIdOf('user_moder'), $this->userIdOf('user_member_1')], 'subject' => 'Saturday', 'body' => 'See you?']];

        $this->ok(Request::METHOD_POST, self::SENT, $payload, 'user_member', Response::HTTP_CREATED);
        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::SENT, Response::HTTP_CONFLICT, $payload, 'user_member', $message);
        self::assertSame($before, $this->rows(), 'Le premier destinataire, dont la boîte a de la place, ne reçoit rien non plus.');

        // Une place libérée : le message passe.
        $this->ok(Request::METHOD_DELETE, self::RECEIVED . '/' . MailboxTestDataSeeder::MEMBER1_HELLO_ID, [], 'user_member_1', Response::HTTP_NO_CONTENT);
        $this->ok(Request::METHOD_POST, self::SENT, $payload, 'user_member', Response::HTTP_CREATED);
    }

    public static function provideRefusedMessages(): Generator
    {
        yield 'Unknown member' => [['user_member', 'user_admin'], 'Saturday', 'See you on Saturday?', 'No member matches the account "4ab565aa-2eb4-5eee-8310-bb88f6faa26e".'];
        yield 'No recipient' => [[], 'Saturday', 'See you on Saturday?', 'A message needs at least one recipient.'];
        yield 'Oneself among others' => [['user_member', 'user_member_1'], 'Saturday', 'See you on Saturday?', 'You cannot send a message to yourself.'];
        yield 'Oneself' => [['user_member_1'], 'Saturday', 'See you on Saturday?', 'You cannot send a message to yourself.'];
        yield 'Twice the same' => [['user_member', 'user_member'], 'Saturday', 'See you on Saturday?', 'Each recipient can only be named once.'];
        yield 'Subject too short' => [['user_member'], 'Hi', 'See you on Saturday?', 'The subject must be at least 5 characters long.'];
        yield 'Subject too short without its spaces' => [['user_member'], ' abcd ', 'See you on Saturday?', 'The subject must be at least 5 characters long.'];
        yield 'Subject too long' => [['user_member'], str_repeat('é', 81), 'See you on Saturday?', 'The subject must be at most 80 characters long.'];
        yield 'Subject made of spaces' => [['user_member'], '   ', 'See you on Saturday?', 'The subject cannot be empty.'];
        yield 'Body too short' => [['user_member'], 'Saturday', 'abcd', 'The message must be at least 5 characters long.'];
        yield 'Body made of spaces' => [['user_member'], 'Saturday', "\n  ", 'The message cannot be empty.'];
        yield 'Blank body' => [['user_member'], 'Saturday', '', 'body: This value should not be blank.'];
        yield 'Control character' => [['user_member'], 'Saturday', "Hello\0there", 'A text cannot contain control characters.'];
        yield 'Body too long' => [['user_member'], 'Saturday', str_repeat('a', 1001), 'The message must be at most 1000 characters long.'];
        yield 'Not a UUID' => [['not-a-uuid'], 'Saturday', 'See you on Saturday?', 'recipientIds[0]: This value is not a valid UUID.'];
        yield 'Unused UUID version' => [['01890a5d-ac96-774b-bcce-b302099a8057'], 'Saturday', 'See you on Saturday?', 'recipientIds[0]: This value is not a valid UUID.'];
        yield 'Blank subject' => [['user_member'], '', 'See you on Saturday?', 'subject: This value should not be blank.'];
    }

    /**
     * @param list<string> $recipients noms d'utilisateurs de test, ou valeurs envoyées telles quelles
     */
    #[DataProvider('provideRefusedMessages')]
    public function testPostIsRefusedAndSendsNothing(array $recipients, string $subject, string $body, string $message): void
    {
        $recipientIds = array_map(fn (string $recipient): string => str_starts_with($recipient, 'user_') ? $this->userIdOf($recipient) : $recipient, $recipients);

        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::SENT, Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => ['recipientIds' => $recipientIds, 'subject' => $subject, 'body' => $body]], 'user_member_1', $message);

        self::assertSame($before, $this->rows());
    }

    public function testPostToADeletedAccountIsRefused(): void
    {
        $this->deleteAccount('user_member');
        $before = $this->rows();

        $this->fails(
            Request::METHOD_POST,
            self::SENT,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            ['json' => ['recipientIds' => [$this->userIdOf('user_moder'), $this->userIdOf('user_member')], 'subject' => 'Saturday', 'body' => 'See you?']],
            'user_member_1',
            sprintf('No member matches the account "%s".', $this->userIdOf('user_member')),
        );

        self::assertSame($before, $this->rows());
    }

    public static function provideFrenchRefusals(): Generator
    {
        $text = ['subject' => 'Saturday', 'body' => 'See you?'];
        $post = static fn (array $payload): array => [Request::METHOD_POST, self::SENT, ['json' => $payload + $text]];
        $moderate = static fn (array $ids): array => [Request::METHOD_POST, self::MODERATE, ['json' => ['state' => 'read', 'messages' => $ids]]];
        $reply = MailboxTestDataSeeder::MEMBER_REPLY_ID;

        yield 'No recipient' => [...$post(['recipientIds' => []]), 'Un message doit avoir au moins un destinataire.'];
        yield 'Unknown member' => [...$post(['recipientIds' => [self::UNKNOWN_ID]]), 'Aucun membre ne correspond au compte « ' . self::UNKNOWN_ID . ' ».'];
        yield 'Subject too short' => [...$post(['recipientIds' => [self::UNKNOWN_ID], 'subject' => 'Hi']), 'Le sujet doit contenir au moins 5 caractères.'];
        yield 'Body too long' => [...$post(['recipientIds' => [self::UNKNOWN_ID], 'body' => str_repeat('a', 1001)]), 'Le message doit contenir au plus 1000 caractères.'];
        yield 'Unknown state' => [Request::METHOD_GET, self::RECEIVED . '?state=x', [], "« x » n'est pas un état de message : utilisez « unread », « read », « archived » ou « deleted »."];
        yield 'Unknown message' => [Request::METHOD_GET, self::RECEIVED . '/' . self::UNKNOWN_ID, [], 'Message introuvable.'];
        yield 'Nothing selected' => [...$moderate([]), 'Sélectionnez au moins un message.'];
        yield 'Selected twice' => [...$moderate([$reply, $reply]), "Chaque message ne peut être sélectionné qu'une fois."];
        yield 'Not a state' => [Request::METHOD_PATCH, self::MEMBER_REPLY, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => 'x']], "state: L'état doit être l'un des suivants : unread, read, archived, deleted."];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('provideFrenchRefusals')]
    public function testARefusalIsExplainedInTheRequestedLanguage(string $method, string $url, array $options, string $message): void
    {
        $options['headers'] = ['Accept-Language' => 'fr-FR,fr;q=0.9'] + ($options['headers'] ?? []);

        $response = $this->request($method, $url, $options + $this->as('user_member'));
        self::assertNotNull($response);
        self::assertSame($message, $response->toArray(false)['detail'] ?? null);
    }

    // ------------------------------------------------------------------ compte supprimé

    /**
     * Ce que fera le handler de `identity.user.deleted` : la boîte du compte est vidée, et ses messages
     * restent chez leurs destinataires, sans auteur.
     */
    public function testADeletedAccountEmptiesItsMailboxAndLeavesItsMessagesWithoutSender(): void
    {
        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        self::assertInstanceOf(CommandBusInterface::class, $commandBus);
        $commandBus->dispatch(new ForgetMailboxMemberCommand($this->userIdOf('user_member')));

        self::assertSame([], $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_member'));
        self::assertSame([], $this->ok(Request::METHOD_GET, self::SENT, [], 'user_member'));

        $kept = $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_moder');
        self::assertSame([MailboxTestDataSeeder::MODER_HELLO_ID], array_column($kept, 'id'));
        self::assertSame([MailboxTestDataSeeder::HELLO_ID, MailboxTestDataSeeder::REPLY_ID], array_column($this->rows()['messages'], 'id'), "Le message que lui seul gardait d'un auteur parti disparaît.");
        self::assertSame('Hello there', $kept[0]['subject']);
        self::assertArrayNotHasKey('sender', $kept[0]);
    }

    /**
     * Son jeton survit à son compte : le message arriverait après l'effacement de son auteur.
     */
    public function testPostByADeletedAccountIsRefused(): void
    {
        $this->deleteAccount('user_member_1');
        $before = $this->rows();

        $this->fails(Request::METHOD_POST, self::SENT, Response::HTTP_FORBIDDEN, ['json' => ['recipientIds' => [$this->userIdOf('user_member')], 'subject' => 'Saturday', 'body' => 'See you?']], 'user_member_1', 'This account has been deleted.');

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
    private function reply(): array
    {
        return [
            'id' => MailboxTestDataSeeder::MEMBER_REPLY_ID,
            'state' => 'unread',
            'subject' => 'Re: Hello there',
            'body' => 'Body of Re: Hello there',
            'sender' => $this->memberOf('user_moder', 'moder'),
            'createdAt' => $this->date('2026-01-02 10:00:00'),
            'updatedAt' => $this->date('2026-01-02 10:00:00'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function old(): array
    {
        return [
            'id' => MailboxTestDataSeeder::MEMBER_OLD_ID,
            'state' => 'archived',
            'subject' => 'Old news',
            'body' => 'Body of Old news',
            'createdAt' => $this->date('2026-01-03 10:00:00'),
            'updatedAt' => $this->date('2026-01-03 10:00:00'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hello(): array
    {
        return [
            'id' => MailboxTestDataSeeder::HELLO_ID,
            'subject' => 'Hello there',
            'body' => 'Body of Hello there',
            'recipients' => [$this->memberOf('user_moder', 'moder'), $this->memberOf('user_member_1', 'member1')],
            'createdAt' => $this->date('2026-01-01 10:00:00'),
        ];
    }

    /**
     * @return array{userAccountId: string, username: string|null}
     */
    private function memberOf(string $username, ?string $pseudo): array
    {
        return ['userAccountId' => $this->userIdOf($username), 'username' => $pseudo];
    }

    private function date(string $date): string
    {
        return new DateTimeImmutable($date)->format(DateTimeInterface::ATOM);
    }

    /**
     * Tous les messages et toutes les copies, tels qu'ils sont en base.
     *
     * @return array{messages: list<array<string, mixed>>, copies: list<array<string, mixed>>}
     */
    private function rows(): array
    {
        $connection = $this->getManager()->getConnection();

        return [
            'messages' => $connection->fetchAllAssociative('SELECT * FROM mailbox_message ORDER BY id'),
            'copies' => $connection->fetchAllAssociative('SELECT * FROM mailbox_received_message ORDER BY id'),
        ];
    }

    private function sentMessage(string $id, string $sender, string $createdAt): void
    {
        $this->getManager()->getConnection()->insert('mailbox_message', [
            'id' => $id,
            'sender_id' => $this->userIdOf($sender),
            'subject' => 'Sent before',
            'body' => 'Body of Sent before',
            'recipient_ids' => '[]',
            'created_at' => $createdAt,
        ]);
    }

    /**
     * Des copies d'un même état, chacune de son message ; la n-ième est `copy_<état>_<n>`.
     */
    private function receivedMessages(string $recipient, int $count, string $state, string $createdAt = '2025-01-01 10:00:00'): void
    {
        $messages = [];
        $copies = [];

        for ($i = 1; $i <= $count; ++$i) {
            $messageId = $this->userIdOf('message_' . $state . '_' . $i);
            $messages[] = sprintf("('%s', NULL, 'Filler', 'Filler', '[]', '%s')", $messageId, $createdAt);
            $copies[] = sprintf("('%s', '%s', '%s', '%s', '%s', '%s')", $this->userIdOf('copy_' . $state . '_' . $i), $messageId, $this->userIdOf($recipient), $state, $createdAt, $createdAt);
        }

        $connection = $this->getManager()->getConnection();
        $connection->executeStatement('INSERT INTO mailbox_message (id, sender_id, subject, body, recipient_ids, created_at) VALUES ' . implode(', ', $messages));
        $connection->executeStatement('INSERT INTO mailbox_received_message (id, message_id, recipient_id, state, created_at, updated_at) VALUES ' . implode(', ', $copies));
    }

    private function deleteAccount(string $username): void
    {
        $this->getManager()->getConnection()->update('member', ['status' => 'deleted'], ['user_account_id' => $this->userIdOf($username)]);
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
