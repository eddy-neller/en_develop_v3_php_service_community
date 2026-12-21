<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Command;

use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\UseCase\Command\ChangeReceivedMessageState\ChangeReceivedMessageStateCommand;
use App\Application\Mailbox\UseCase\Command\ChangeReceivedMessageState\ChangeReceivedMessageStateCommandHandler;
use App\Domain\Mailbox\Event\ReceivedMessageStateChangedEvent;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class ChangeReceivedMessageStateTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->storeMessage();
        $this->storeCopy();
    }

    public function testTheRecipientMarksTheCopyRead(): void
    {
        $item = $this->change(MailboxIds::BOB, 'read');

        $this->assertSame(MailboxIds::COPY, $item->id);
        $this->assertSame('read', $item->state);
        $this->assertSame('Saturday', $item->subject);
        $this->assertSame('alice', $item->sender?->username);
        $this->assertEquals($this->now(), $item->updatedAt);
        $this->assertSame([MailboxIds::COPY], $this->copies->readForUpdate, 'La copie est relue sous verrou.');
        $this->assertSame([ReceivedMessageStateChangedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testACopyWhoseSenderIsGoneShowsNoSender(): void
    {
        $this->storeMessage(null);

        $item = $this->change(MailboxIds::BOB, 'archived');

        $this->assertNull($item->sender);
        $this->assertSame([], $this->members->calls);
    }

    public function testAnotherMemberDoesNotFindTheCopy(): void
    {
        $this->expectException(MessageNotFoundException::class);

        try {
            $this->change(MailboxIds::ALICE, 'read');
        } finally {
            $this->assertSame(ReceivedMessageState::Unread, $this->copies->copies[MailboxIds::COPY]->getState());
        }
    }

    public function testAnUnknownCopyIsNotFound(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->handler()->handle(new ChangeReceivedMessageStateCommand(MailboxIds::OTHER_COPY, MailboxIds::BOB, 'read'));
    }

    public function testAMissingMessageIsNotFound(): void
    {
        unset($this->messages->messages[MailboxIds::MESSAGE]);

        $this->expectException(MessageNotFoundException::class);

        $this->change(MailboxIds::BOB, 'read');
    }

    public function testAnUnknownStateIsRefusedBeforeReadingAnything(): void
    {
        $this->expectException(InvalidReceivedMessageStateException::class);
        $this->expectExceptionMessage('"spam" is not a message state: use "unread", "read", "archived" or "deleted".');

        try {
            $this->change(MailboxIds::BOB, 'spam');
        } finally {
            $this->assertSame([], $this->copies->readForUpdate);
        }
    }

    private function change(string $member, string $state): ReceivedMessageItem
    {
        return $this->handler()->handle(new ChangeReceivedMessageStateCommand(MailboxIds::COPY, $member, $state));
    }

    private function handler(): ChangeReceivedMessageStateCommandHandler
    {
        return new ChangeReceivedMessageStateCommandHandler($this->copies, $this->messages, $this->members, $this->clock(), $this->transactional(), $this->eventBus);
    }
}
