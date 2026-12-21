<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Command;

use App\Application\Mailbox\UseCase\Command\ForgetMailboxMember\ForgetMailboxMemberCommand;
use App\Application\Mailbox\UseCase\Command\ForgetMailboxMember\ForgetMailboxMemberCommandHandler;
use App\Domain\Mailbox\Event\ReceivedMessageDeletedEvent;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

/**
 * Bob part. Il avait reçu deux messages : celui d'Alice, qui a aussi écrit à Carol, et celui d'un
 * auteur déjà parti, dont il gardait la dernière copie. Il avait écrit à Carol, qui garde sa copie,
 * et à Alice, qui a supprimé la sienne.
 */
final class ForgetMailboxMemberTest extends TestCase
{
    use MailboxTestTrait;

    private const string FROM_BOB_TO_CAROL = '770e8400-e29b-41d4-a716-446655440003';

    private const string FROM_BOB_TO_ALICE = '770e8400-e29b-41d4-a716-446655440004';

    protected function setUp(): void
    {
        $this->setUpMailbox();

        $this->storeMessage(MailboxIds::ALICE, [MailboxIds::BOB, MailboxIds::CAROL], MailboxIds::MESSAGE);
        $this->storeCopy(MailboxIds::BOB, ReceivedMessageState::Read, MailboxIds::COPY, MailboxIds::MESSAGE);
        $this->storeCopy(MailboxIds::CAROL, ReceivedMessageState::Unread, MailboxIds::THIRD_COPY, MailboxIds::MESSAGE);

        $this->storeMessage(null, [MailboxIds::BOB], MailboxIds::OTHER_MESSAGE);
        $this->storeCopy(MailboxIds::BOB, ReceivedMessageState::Archived, MailboxIds::OTHER_COPY, MailboxIds::OTHER_MESSAGE);

        $this->storeMessage(MailboxIds::BOB, [MailboxIds::CAROL], self::FROM_BOB_TO_CAROL);
        $this->storeCopy(MailboxIds::CAROL, ReceivedMessageState::Unread, '880e8400-e29b-41d4-a716-446655440004', self::FROM_BOB_TO_CAROL);

        $this->storeMessage(MailboxIds::BOB, [MailboxIds::ALICE], self::FROM_BOB_TO_ALICE);
    }

    public function testItEmptiesTheMailboxAndLeavesTheMessagesOfOthersWithoutSender(): void
    {
        $this->forget();

        $this->assertSame([MailboxIds::THIRD_COPY, '880e8400-e29b-41d4-a716-446655440004'], array_keys($this->copies->copies));
        $this->assertSame([MailboxIds::MESSAGE, self::FROM_BOB_TO_CAROL], array_keys($this->messages->messages));
        $this->assertSame(MailboxIds::ALICE, $this->messages->messages[MailboxIds::MESSAGE]->getSenderId()?->toString());
        $this->assertNull($this->messages->messages[self::FROM_BOB_TO_CAROL]->getSenderId(), 'Carol garde le message, sans auteur.');
        $this->assertSame([ReceivedMessageDeletedEvent::class, ReceivedMessageDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testReplayedItChangesNothing(): void
    {
        $this->forget();
        $copies = $this->copies->copies;
        $messages = $this->messages->messages;

        $this->forget();

        $this->assertSame($copies, $this->copies->copies);
        $this->assertSame($messages, $this->messages->messages);
    }

    private function forget(): void
    {
        new ForgetMailboxMemberCommandHandler($this->copies, $this->messages, $this->clock(), $this->transactional(), $this->eventBus)
            ->handle(new ForgetMailboxMemberCommand(MailboxIds::BOB));
    }
}
