<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Mailbox;

use App\Application\Mailbox\Port\MessageRepositoryInterface;
use App\Application\Mailbox\Port\ReceivedMessageRepositoryInterface;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Trois messages, du plus ancien au plus récent :
 *
 * | Message | Auteur        | Copies                                               |
 * |---------|---------------|------------------------------------------------------|
 * | HELLO   | `user_member` | `user_moder` (read), `user_member_1` (unread)        |
 * | REPLY   | `user_moder`  | `user_member` (unread)                               |
 * | OLD     | compte parti  | `user_member` (archived)                             |
 *
 * Trois membres sont connus ici, comme s'ils étaient arrivés par le bus : `user_member` (« member »),
 * `user_member_1` (« member1 ») et `user_moder` (« moder »). `user_admin` et `user_moder_1` ne le sont
 * pas : on ne peut pas leur écrire.
 */
final readonly class MailboxTestDataSeeder
{
    public const string HELLO_ID = '6a1e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string REPLY_ID = '6b2f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string OLD_ID = '6c3074d6-f87f-4e7f-ae64-30416ebd8c33';

    public const string MODER_HELLO_ID = '7a1e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string MEMBER1_HELLO_ID = '7b2f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string MEMBER_REPLY_ID = '7c3074d6-f87f-4e7f-ae64-30416ebd8c33';

    public const string MEMBER_OLD_ID = '7d4185e7-0980-4f80-bf75-41527fce9d44';

    public function __construct(
        private MessageRepositoryInterface $messages,
        private ReceivedMessageRepositoryInterface $copies,
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, string> $userIds identifiant de compte de chaque utilisateur de test
     */
    public function seed(array $userIds): void
    {
        $this->message(self::HELLO_ID, $userIds['user_member'], [$userIds['user_moder'], $userIds['user_member_1']], 'Hello there', 1);
        $this->copy(self::MODER_HELLO_ID, self::HELLO_ID, $userIds['user_moder'], ReceivedMessageState::Read, 1);
        $this->copy(self::MEMBER1_HELLO_ID, self::HELLO_ID, $userIds['user_member_1'], ReceivedMessageState::Unread, 1);

        $this->message(self::REPLY_ID, $userIds['user_moder'], [$userIds['user_member']], 'Re: Hello there', 2);
        $this->copy(self::MEMBER_REPLY_ID, self::REPLY_ID, $userIds['user_member'], ReceivedMessageState::Unread, 2);

        $this->message(self::OLD_ID, null, [$userIds['user_member']], 'Old news', 3);
        $this->copy(self::MEMBER_OLD_ID, self::OLD_ID, $userIds['user_member'], ReceivedMessageState::Archived, 3);

        $this->member($userIds['user_member'], 'member');
        $this->member($userIds['user_member_1'], 'member1');
        $this->member($userIds['user_moder'], 'moder');
    }

    /**
     * @param list<string> $recipients
     */
    private function message(string $id, ?string $sender, array $recipients, string $subject, int $day): void
    {
        $this->messages->add(Message::reconstitute(
            id: MessageId::fromString($id),
            senderId: null === $sender ? null : MemberId::fromString($sender),
            subject: MessageSubject::fromString($subject),
            body: MessageBody::fromString('Body of ' . $subject),
            recipientIds: array_map(MemberId::fromString(...), $recipients),
            createdAt: new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day)),
        ));
    }

    private function copy(string $id, string $messageId, string $recipient, ReceivedMessageState $state, int $day): void
    {
        $at = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));

        $this->copies->add(ReceivedMessage::reconstitute(
            id: ReceivedMessageId::fromString($id),
            messageId: MessageId::fromString($messageId),
            recipientId: MemberId::fromString($recipient),
            state: $state,
            createdAt: $at,
            updatedAt: $at,
        ));
    }

    /**
     * En SQL : la messagerie lit la table des membres sans dépendre de leur domaine, et ce jeu de
     * données non plus.
     */
    private function member(string $userAccountId, string $username): void
    {
        $this->connection->insert('member', [
            'user_account_id' => $userAccountId,
            'username' => $username,
            'username_as_of' => '2026-01-01 10:00:00',
            'status' => 'active',
            'profile' => '{}',
            'userbar_name' => null,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }
}
