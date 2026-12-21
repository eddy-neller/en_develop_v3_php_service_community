<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Mailbox\UseCase\Command;

use App\Application\Mailbox\ReadModel\ModerationResult;
use App\Application\Mailbox\UseCase\Command\ModerateReceivedMessages\ModerateReceivedMessagesCommand;
use App\Application\Mailbox\UseCase\Command\ModerateReceivedMessages\ModerateReceivedMessagesCommandHandler;
use App\Domain\Mailbox\Event\ReceivedMessageStateChangedEvent;
use App\Domain\Mailbox\Exception\InvalidMessageBatchException;
use App\Domain\Mailbox\Exception\InvalidReceivedMessageStateException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Tests\Application\Unit\Mailbox\MailboxIds;
use App\Tests\Application\Unit\Mailbox\MailboxTestTrait;
use PHPUnit\Framework\TestCase;

final class ModerateReceivedMessagesTest extends TestCase
{
    use MailboxTestTrait;

    protected function setUp(): void
    {
        $this->setUpMailbox();
        $this->storeMessage(recipients: [MailboxIds::BOB, MailboxIds::CAROL]);
        $this->storeCopy(MailboxIds::BOB, ReceivedMessageState::Unread, MailboxIds::COPY);
        $this->storeCopy(MailboxIds::BOB, ReceivedMessageState::Archived, MailboxIds::OTHER_COPY);
        $this->storeCopy(MailboxIds::CAROL, ReceivedMessageState::Unread, MailboxIds::THIRD_COPY);
    }

    public function testTheWholeBatchMovesToTheState(): void
    {
        $result = $this->moderate([MailboxIds::OTHER_COPY, MailboxIds::COPY], 'deleted');

        $this->assertSame(2, $result->count);
        $this->assertSame([MailboxIds::OTHER_COPY, MailboxIds::COPY], $result->processedIds);
        $this->assertSame(ReceivedMessageState::Deleted, $this->copies->copies[MailboxIds::COPY]->getState());
        $this->assertSame(ReceivedMessageState::Deleted, $this->copies->copies[MailboxIds::OTHER_COPY]->getState());
        $this->assertSame([MailboxIds::OTHER_COPY, MailboxIds::COPY], $this->copies->readForUpdate);
        $this->assertSame([ReceivedMessageStateChangedEvent::class, ReceivedMessageStateChangedEvent::class], $this->eventBus->publishedClasses());
    }

    public function testACopyFromAnotherMailboxRefusesTheBatch(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->moderate([MailboxIds::COPY, MailboxIds::THIRD_COPY], 'read');
    }

    public function testAnUnknownCopyRefusesTheBatch(): void
    {
        $this->expectException(MessageNotFoundException::class);

        $this->moderate([MailboxIds::COPY, '880e8400-e29b-41d4-a716-446655440077'], 'read');
    }

    public function testAnEmptyBatchIsRefused(): void
    {
        $this->expectException(InvalidMessageBatchException::class);

        $this->moderate([], 'read');
    }

    public function testAnUnknownStateIsRefused(): void
    {
        $this->expectException(InvalidReceivedMessageStateException::class);

        $this->moderate([MailboxIds::COPY], 'spam');
    }

    /**
     * @param list<string> $ids
     */
    private function moderate(array $ids, string $state): ModerationResult
    {
        return new ModerateReceivedMessagesCommandHandler($this->copies, $this->clock(), $this->transactional(), $this->eventBus)
            ->handle(new ModerateReceivedMessagesCommand(MailboxIds::BOB, $ids, $state));
    }
}
