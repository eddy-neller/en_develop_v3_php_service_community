<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Command;

use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Mailbox\UseCase\Command\SendMessage\SendMessageCommand;
use App\Application\Mailbox\UseCase\Command\SendMessage\SendMessageCommandHandler;
use App\Domain\Mailbox\Event\MessageDeliveredEvent;
use App\Domain\Mailbox\Event\MessageSentEvent;
use App\Domain\Mailbox\Exception\DeletedSenderException;
use App\Domain\Mailbox\Exception\InvalidMessageRecipientsException;
use App\Domain\Mailbox\Exception\InvalidMessageSubjectException;
use App\Domain\Mailbox\Exception\MailboxFullException;
use App\Domain\Mailbox\Exception\UnknownMailboxMemberException;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class SendMessageTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
    }

    public function testItSendsTheMessageAndAnUnreadCopyToEachRecipient(): void
    {
        $item = $this->send([MailboxIds::BOB, MailboxIds::CAROL]);

        $this->assertSame(MailboxIds::NEXT_MESSAGE, $item->id);
        $this->assertSame('Saturday', $item->subject);
        $this->assertSame('See you on Saturday?', $item->body);
        $this->assertSame(['bob', 'carol'], array_map(static fn (MailboxMember $member): ?string => $member->username, $item->recipients));
        $this->assertEquals($this->now(), $item->createdAt);

        $this->assertArrayHasKey(MailboxIds::NEXT_MESSAGE, $this->messages->messages);
        $this->assertSame([MailboxIds::NEXT_COPIES[0], MailboxIds::NEXT_COPIES[1]], array_keys($this->copies->copies));
        $this->assertSame(
            [MailboxIds::BOB, MailboxIds::CAROL],
            array_map(static fn (ReceivedMessage $copy): string => $copy->getRecipientId()->toString(), array_values($this->copies->copies)),
        );
        $this->assertSame(ReceivedMessageState::Unread, $this->copies->copies[MailboxIds::NEXT_COPIES[0]]->getState());
        $this->assertSame([[MailboxIds::BOB, MailboxIds::CAROL]], $this->copies->lockedMailboxes, "Les boîtes sont verrouillées avant d'être comptées.");
        $this->assertSame([MessageSentEvent::class, MessageDeliveredEvent::class, MessageDeliveredEvent::class], $this->eventBus->publishedClasses());
        $this->assertCount(1, $this->members->calls);
    }

    public function testASenderNotYetKnownHereMayWrite(): void
    {
        $item = $this->send([MailboxIds::BOB], MailboxIds::DAVE);

        $this->assertSame(MailboxIds::NEXT_MESSAGE, $item->id);
    }

    public function testADeletedSenderMayNotWrite(): void
    {
        $this->members->deleted = [MailboxIds::DAVE];

        $this->expectException(DeletedSenderException::class);
        $this->expectExceptionMessage('This account has been deleted.');

        try {
            $this->send([MailboxIds::BOB], MailboxIds::DAVE);
        } finally {
            $this->assertSame([], $this->messages->messages);
            $this->assertSame([], $this->copies->copies);
        }
    }

    public function testEveryRecipientMustBeAKnownMember(): void
    {
        $this->expectException(UnknownMailboxMemberException::class);
        $this->expectExceptionMessage(sprintf('No member matches the account "%s".', MailboxIds::DAVE));

        try {
            $this->send([MailboxIds::BOB, MailboxIds::DAVE]);
        } finally {
            $this->assertSame([], $this->messages->messages);
            $this->assertSame([], $this->copies->copies);
        }
    }

    public function testTheMessageRulesAreTheDomainOnes(): void
    {
        $this->expectException(InvalidMessageRecipientsException::class);

        $this->send([MailboxIds::ALICE]);
    }

    public function testAnInvalidSubjectSendsNothing(): void
    {
        $this->expectException(InvalidMessageSubjectException::class);

        $this->handler()->handle(new SendMessageCommand(MailboxIds::ALICE, [MailboxIds::BOB], 'Hi', 'See you on Saturday?'));
    }

    public function testAFullMailboxStopsTheMessageForEveryone(): void
    {
        $this->fillMailbox(MailboxIds::CAROL, ReceivedMessage::MAX_UNREAD, ReceivedMessageState::Unread);

        $this->expectException(MailboxFullException::class);
        $this->expectExceptionMessage('"carol" already has 80 unread messages.');

        $this->send([MailboxIds::BOB, MailboxIds::CAROL]);
    }

    public function testTheRefusalNamesAMemberWithoutUsernameByAccount(): void
    {
        $this->members->know(MailboxIds::CAROL, null);
        $this->fillMailbox(MailboxIds::CAROL, ReceivedMessage::MAX_STORED, ReceivedMessageState::Read);

        $this->expectException(MailboxFullException::class);
        $this->expectExceptionMessage(sprintf('The mailbox of "%s" is full (2000 messages).', MailboxIds::CAROL));

        $this->send([MailboxIds::CAROL]);
    }

    /**
     * @param list<string> $recipients
     */
    private function send(array $recipients, string $sender = MailboxIds::ALICE): SentMessageItem
    {
        return $this->handler()->handle(new SendMessageCommand($sender, $recipients, 'Saturday', 'See you on Saturday?'));
    }

    private function handler(): SendMessageCommandHandler
    {
        return new SendMessageCommandHandler($this->messages, $this->copies, $this->members, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
