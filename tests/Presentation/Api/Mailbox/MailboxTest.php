<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Mailbox;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Application\Mailbox\UseCase\Command\ForgetMailboxMember\ForgetMailboxMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Tests\Presentation\Api\BaseTest;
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

        self::assertSame([MailboxTestDataSeeder::MEMBER_OLD_ID, MailboxTestDataSeeder::MEMBER_REPLY_ID], array_column($messages, 'id'));
        self::assertSame('2', $response->getHeaders()['x-total-count'][0]);
        self::assertSame('archived', $messages[0]['state']);
        self::assertArrayNotHasKey('sender', $messages[0], 'Son auteur est parti.');
        self::assertSame('unread', $messages[1]['state']);
        self::assertSame('Re: Hello there', $messages[1]['subject']);
        self::assertSame('Body of Re: Hello there', $messages[1]['body']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_moder'), 'username' => 'moder'], $messages[1]['sender']);
        self::assertArrayHasKey('createdAt', $messages[1]);
        self::assertArrayHasKey('updatedAt', $messages[1]);
    }

    public function testColReceivedFiltersByState(): void
    {
        $messages = $this->ok(Request::METHOD_GET, self::RECEIVED, ['query' => ['state' => 'unread']], 'user_member');

        self::assertSame([MailboxTestDataSeeder::MEMBER_REPLY_ID], array_column($messages, 'id'));
    }

    public function testColReceivedFiltersOnSeveralStates(): void
    {
        $messages = $this->ok(Request::METHOD_GET, self::RECEIVED, ['query' => ['state' => ['unread', 'read']]], 'user_member');

        self::assertSame([MailboxTestDataSeeder::MEMBER_REPLY_ID], array_column($messages, 'id'), "Le message archivé n'est pas dans la boîte de réception.");
    }

    public function testColReceivedWithAnUnknownStateIsRefused(): void
    {
        $this->fails(Request::METHOD_GET, self::RECEIVED, Response::HTTP_UNPROCESSABLE_ENTITY, ['query' => ['state' => 'spam']], 'user_member', 'is not a message state');
    }

    public function testCountGivesTheBadgeOfNewMessages(): void
    {
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, [], 'user_member'));
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_moder'));
        $this->fails(Request::METHOD_GET, self::COUNT, Response::HTTP_UNPROCESSABLE_ENTITY, ['query' => ['state' => 'spam']], 'user_member');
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
        $message = $this->ok(Request::METHOD_GET, self::MEMBER_REPLY, [], 'user_member');

        self::assertSame('unread', $message['state']);
        self::assertSame('Re: Hello there', $message['subject']);
        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
    }

    public function testGetReceivedFromADeletedAccountHasNoSender(): void
    {
        $message = $this->ok(Request::METHOD_GET, self::MEMBER_OLD, [], 'user_member');

        self::assertSame('Old news', $message['subject']);
        self::assertArrayNotHasKey('sender', $message);
    }

    public function testGetReceivedDoesNotExistForTheOthers(): void
    {
        $this->fails(Request::METHOD_GET, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_moder', 'Message not found.');
        $this->fails(Request::METHOD_GET, self::RECEIVED . '/' . self::UNKNOWN_ID, Response::HTTP_NOT_FOUND, [], 'user_member');
    }

    public function testPatchMarksTheMessage(): void
    {
        $message = $this->patch(self::MEMBER_REPLY, ['state' => 'read'], 'user_member');

        self::assertSame('read', $message['state']);
        self::assertSame(['count' => 0], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
    }

    public static function provideRefusedMarks(): Generator
    {
        yield 'Unknown state' => [self::MEMBER_REPLY, 'user_member', 'spam', Response::HTTP_UNPROCESSABLE_ENTITY, 'The state must be one of: unread, read, archived, deleted.'];
        yield 'Another mailbox' => [self::MEMBER_REPLY, 'user_moder', 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'Unknown message' => [self::RECEIVED . '/' . self::UNKNOWN_ID, 'user_member', 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
    }

    #[DataProvider('provideRefusedMarks')]
    public function testPatchIsRefused(string $url, string $username, string $state, int $code, string $message): void
    {
        $this->fails(Request::METHOD_PATCH, $url, $code, ['headers' => ['Content-Type' => self::MERGE_PATCH], 'json' => ['state' => $state]], $username, $message);
    }

    public function testDeleteRemovesTheCopyOnly(): void
    {
        $this->ok(Request::METHOD_DELETE, self::MEMBER_REPLY, [], 'user_member', Response::HTTP_NO_CONTENT);

        $this->fails(Request::METHOD_GET, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_member');
        self::assertSame([MailboxTestDataSeeder::REPLY_ID], array_column($this->ok(Request::METHOD_GET, self::SENT, [], 'user_moder'), 'id'), 'Son auteur le retrouve dans ses envois.');
    }

    public function testDeleteFromAnotherMailboxDoesNotRevealTheMessage(): void
    {
        $this->fails(Request::METHOD_DELETE, self::MEMBER_REPLY, Response::HTTP_NOT_FOUND, [], 'user_moder');
    }

    // ------------------------------------------------------------------ traitement par lot

    public function testModerateMovesTheWholeBatch(): void
    {
        $ids = [MailboxTestDataSeeder::MEMBER_REPLY_ID, MailboxTestDataSeeder::MEMBER_OLD_ID];

        $result = $this->ok(Request::METHOD_POST, self::MODERATE, ['json' => ['state' => 'deleted', 'messages' => $ids]], 'user_member');

        self::assertSame(['count' => 2, 'processedIds' => $ids], $result);
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'deleted']], 'user_member'));
    }

    public static function provideRefusedBatches(): Generator
    {
        yield 'Another mailbox in it' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID, MailboxTestDataSeeder::MODER_HELLO_ID], 'read', Response::HTTP_NOT_FOUND, 'Message not found.'];
        yield 'Empty' => [[], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'Select at least one message.'];
        yield 'Twice the same' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID, MailboxTestDataSeeder::MEMBER_REPLY_ID], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'Each message can only be selected once.'];
        yield 'Not a UUID' => [['not-a-uuid'], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'messages[0]'];
        yield 'Unused UUID version' => [['01890a5d-ac96-774b-bcce-b302099a8057'], 'read', Response::HTTP_UNPROCESSABLE_ENTITY, 'messages[0]: This value is not a valid UUID.'];
        yield 'Unknown state' => [[MailboxTestDataSeeder::MEMBER_REPLY_ID], 'spam', Response::HTTP_UNPROCESSABLE_ENTITY, 'The state must be one of'];
    }

    /**
     * @param list<string> $ids
     */
    #[DataProvider('provideRefusedBatches')]
    public function testModerateIsRefusedAsAWhole(array $ids, string $state, int $code, string $message): void
    {
        $this->fails(Request::METHOD_POST, self::MODERATE, $code, ['json' => ['state' => $state, 'messages' => $ids]], 'user_member', $message);

        self::assertSame(['count' => 1], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'), "Rien n'a changé.");
    }

    // ------------------------------------------------------------------ envois

    public function testColSentListsTheMessagesOfTheMemberWithTheirRecipients(): void
    {
        $messages = $this->ok(Request::METHOD_GET, self::SENT, [], 'user_member');

        self::assertSame([MailboxTestDataSeeder::HELLO_ID], array_column($messages, 'id'));
        self::assertSame('Hello there', $messages[0]['subject']);
        self::assertSame(
            [
                ['userAccountId' => $this->userIdOf('user_moder'), 'username' => 'moder'],
                ['userAccountId' => $this->userIdOf('user_member_1'), 'username' => 'member1'],
            ],
            $messages[0]['recipients'],
        );
        self::assertArrayNotHasKey('state', $messages[0], "Rien ne dit si un destinataire l'a lu.");
    }

    public function testGetSentIsForItsSenderOnly(): void
    {
        self::assertSame(MailboxTestDataSeeder::HELLO_ID, $this->ok(Request::METHOD_GET, self::HELLO, [], 'user_member')['id']);

        $this->fails(Request::METHOD_GET, self::HELLO, Response::HTTP_NOT_FOUND, [], 'user_moder', 'Message not found.');
    }

    public function testPostSendsAnUnreadCopyToEachRecipient(): void
    {
        $sent = $this->ok(Request::METHOD_POST, self::SENT, ['json' => [
            'recipientIds' => [$this->userIdOf('user_member'), $this->userIdOf('user_moder')],
            'subject' => 'Saturday',
            'body' => 'See you on Saturday?',
        ]], 'user_member_1', Response::HTTP_CREATED);

        self::assertSame('Saturday', $sent['subject']);
        self::assertSame(['member', 'moder'], array_column($sent['recipients'], 'username'));

        $received = $this->ok(Request::METHOD_GET, self::RECEIVED, [], 'user_moder');
        self::assertSame('Saturday', $received[0]['subject']);
        self::assertSame('unread', $received[0]['state']);
        self::assertSame(['userAccountId' => $this->userIdOf('user_member_1'), 'username' => 'member1'], $received[0]['sender']);
        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, ['query' => ['state' => 'unread']], 'user_member'));
    }

    public static function provideRefusedMessages(): Generator
    {
        yield 'Unknown member' => [['user_member', 'user_admin'], 'Saturday', 'See you on Saturday?', 'No member matches the account'];
        yield 'No recipient' => [[], 'Saturday', 'See you on Saturday?', 'A message needs at least one recipient.'];
        yield 'Oneself' => [['user_member_1'], 'Saturday', 'See you on Saturday?', 'You cannot send a message to yourself.'];
        yield 'Twice the same' => [['user_member', 'user_member'], 'Saturday', 'See you on Saturday?', 'Each recipient can only be named once.'];
        yield 'Subject too short' => [['user_member'], 'Hi', 'See you on Saturday?', 'The subject must be at least 5 characters long.'];
        yield 'Body too long' => [['user_member'], 'Saturday', str_repeat('a', 1001), 'The message must be at most 1000 characters long.'];
        yield 'Not a UUID' => [['not-a-uuid'], 'Saturday', 'See you on Saturday?', 'recipientIds[0]'];
        yield 'Unused UUID version' => [['01890a5d-ac96-774b-bcce-b302099a8057'], 'Saturday', 'See you on Saturday?', 'recipientIds[0]: This value is not a valid UUID.'];
        yield 'Blank subject' => [['user_member'], '', 'See you on Saturday?', 'subject'];
    }

    /**
     * @param list<string> $recipients noms d'utilisateurs de test, ou valeurs envoyées telles quelles
     */
    #[DataProvider('provideRefusedMessages')]
    public function testPostIsRefusedAndSendsNothing(array $recipients, string $subject, string $body, string $message): void
    {
        $recipientIds = array_map(fn (string $recipient): string => str_starts_with($recipient, 'user_') ? $this->userIdOf($recipient) : $recipient, $recipients);

        $this->fails(Request::METHOD_POST, self::SENT, Response::HTTP_UNPROCESSABLE_ENTITY, ['json' => ['recipientIds' => $recipientIds, 'subject' => $subject, 'body' => $body]], 'user_member_1', $message);

        self::assertSame(['count' => 2], $this->ok(Request::METHOD_GET, self::COUNT, [], 'user_member'));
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
        self::assertSame('Hello there', $kept[0]['subject']);
        self::assertArrayNotHasKey('sender', $kept[0]);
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
