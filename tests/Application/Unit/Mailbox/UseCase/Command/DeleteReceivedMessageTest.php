<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Command;

use App\Application\Mailbox\UseCase\Command\DeleteReceivedMessage\DeleteReceivedMessageCommand;
use App\Application\Mailbox\UseCase\Command\DeleteReceivedMessage\DeleteReceivedMessageCommandHandler;
use App\Domain\Mailbox\Event\ReceivedMessageDeletedEvent;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class DeleteReceivedMessageTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
    }

    public function testTheRecipientDeletesTheirCopyAndTheMessageStaysForItsSender(): void
    {
        $this->storeMessage();
        $this->storeCopy();

        $this->delete(MailboxIds::BOB);

        $this->assertSame([], $this->copies->copies);
        $this->assertArrayHasKey(MailboxIds::MESSAGE, $this->messages->messages);
        $this->assertSame([MailboxIds::COPY], $this->copies->readForUpdate);
        $this->assertSame([ReceivedMessageDeletedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testTheLastCopyOfAMessageWithoutSenderTakesTheMessageAlong(): void
    {
        $this->storeMessage(null);
        $this->storeCopy();

        $this->delete(MailboxIds::BOB);

        $this->assertSame([], $this->messages->messages);
    }

    public function testAnotherMemberDoesNotFindTheCopy(): void
    {
        $this->storeMessage();
        $this->storeCopy();

        $this->expectException(MessageNotFoundException::class);

        try {
            $this->delete(MailboxIds::ALICE);
        } finally {
            $this->assertArrayHasKey(MailboxIds::COPY, $this->copies->copies);
        }
    }

    public function testAnUnknownCopyIsNotFound(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->delete(MailboxIds::BOB);
    }

    private function delete(string $member): void
    {
        new DeleteReceivedMessageCommandHandler($this->copies, $this->messages, $this->clock(), $this->transactional(), $this->eventBus)
            ->handle(new DeleteReceivedMessageCommand(MailboxIds::COPY, $member));
    }
}
