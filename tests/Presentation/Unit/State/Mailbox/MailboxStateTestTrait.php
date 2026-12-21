<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox;

use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Presentation\Mailbox\Security\CurrentMember;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\UserInterface;

trait MailboxStateTestTrait
{
    private const string COPY_ID = '880e8400-e29b-41d4-a716-446655440001';

    private const string MESSAGE_ID = '770e8400-e29b-41d4-a716-446655440001';

    private const string SENDER_ID = '550e8400-e29b-41d4-a716-446655440011';

    private const string RECIPIENT_ID = '550e8400-e29b-41d4-a716-446655440022';

    /**
     * Une copie reçue d'« alice » ; sans auteur, celle d'un compte supprimé.
     */
    private function createReceivedItem(string $state = 'unread', bool $withSender = true): ReceivedMessageItem
    {
        return new ReceivedMessageItem(
            id: self::COPY_ID,
            state: $state,
            subject: 'Saturday',
            body: 'See you on Saturday?',
            sender: $withSender ? new MailboxMember(self::SENDER_ID, 'alice') : null,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    /**
     * Un message envoyé à un destinataire que ce service ne connaît pas encore.
     */
    private function createSentItem(): SentMessageItem
    {
        return new SentMessageItem(
            id: self::MESSAGE_ID,
            subject: 'Saturday',
            body: 'See you on Saturday?',
            recipients: [new MailboxMember(self::RECIPIENT_ID, null)],
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
        );
    }

    /**
     * Sans argument, un visiteur anonyme.
     */
    private function currentMember(?string $userAccountId = self::RECIPIENT_ID): CurrentMember
    {
        $user = null;

        if (null !== $userAccountId) {
            $user = $this->createStub(UserInterface::class);
            $user->method('getUserIdentifier')->willReturn($userAccountId);
        }

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        return new CurrentMember($security);
    }
}
