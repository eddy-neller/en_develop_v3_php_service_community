<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\Model;

use App\Domain\Mailbox\Event\MessageSentEvent;
use App\Domain\Mailbox\Exception\InvalidMessageRecipientsException;
use App\Domain\Mailbox\Exception\MessageNotFoundException;
use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageTest extends TestCase
{
    private const string MESSAGE_ID = '770e8400-e29b-41d4-a716-446655440001';

    private const string SENDER = '550e8400-e29b-41d4-a716-446655440011';

    private const string ALICE = '550e8400-e29b-41d4-a716-446655440022';

    private const string BOB = '550e8400-e29b-41d4-a716-446655440033';

    public function testSendKeepsWhatTheSenderWroteAndRecordsTheFact(): void
    {
        $now = new DateTimeImmutable('2026-12-21 10:00:00');

        $message = $this->send([self::ALICE, self::BOB], $now);

        $this->assertSame(self::MESSAGE_ID, $message->getId()->toString());
        $this->assertSame(self::SENDER, $message->getSenderId()?->toString());
        $this->assertSame('Saturday', $message->getSubject()->toString());
        $this->assertSame('See you on Saturday?', $message->getBody()->toString());
        $this->assertSame([self::ALICE, self::BOB], array_map(static fn (MemberId $id): string => $id->toString(), $message->getRecipientIds()));
        $this->assertSame($now, $message->getCreatedAt());

        $events = $message->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(MessageSentEvent::class, $events[0]);
        $this->assertSame(self::MESSAGE_ID, $events[0]->aggregateId());
    }

    public function testSendAcceptsEightRecipients(): void
    {
        $this->assertCount(Message::MAX_RECIPIENTS, $this->send(self::recipients(8))->getRecipientIds());
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function invalidRecipients(): iterable
    {
        yield 'none' => [[], 'A message needs at least one recipient.'];
        yield 'nine' => [self::recipients(9), 'A message cannot have more than 8 recipients.'];
        yield 'twice the same' => [[self::ALICE, self::BOB, self::ALICE], 'Each recipient can only be named once.'];
        yield 'the sender' => [[self::ALICE, self::SENDER], 'You cannot send a message to yourself.'];
    }

    /**
     * @param list<string> $recipients
     */
    #[DataProvider('invalidRecipients')]
    public function testSendRefusesInvalidRecipients(array $recipients, string $error): void
    {
        $this->expectException(InvalidMessageRecipientsException::class);
        $this->expectExceptionMessage($error);

        $this->send($recipients);
    }

    public function testOnlyItsSenderFindsItInTheirSentMessages(): void
    {
        $message = $this->send([self::ALICE]);

        $message->assertSentBy(MemberId::fromString(self::SENDER));

        $this->expectException(MessageNotFoundException::class);
        $this->expectExceptionMessage('Message not found.');

        $message->assertSentBy(MemberId::fromString(self::ALICE));
    }

    public function testAMessageWhoseSenderIsGoneIsNobodysToRead(): void
    {
        $message = Message::reconstitute(
            id: MessageId::fromString(self::MESSAGE_ID),
            senderId: null,
            subject: MessageSubject::fromString('Saturday'),
            body: MessageBody::fromString('See you on Saturday?'),
            recipientIds: [MemberId::fromString(self::ALICE)],
            createdAt: new DateTimeImmutable('2026-12-21 10:00:00'),
        );

        $this->assertNull($message->getSenderId());
        $this->assertSame([], $message->releaseEvents());

        $this->expectException(MessageNotFoundException::class);

        $message->assertSentBy(MemberId::fromString(self::SENDER));
    }

    /**
     * @param list<string> $recipients
     */
    private function send(array $recipients, ?DateTimeImmutable $now = null): Message
    {
        return Message::send(
            id: MessageId::fromString(self::MESSAGE_ID),
            senderId: MemberId::fromString(self::SENDER),
            recipientIds: array_map(static fn (string $id): MemberId => MemberId::fromString($id), $recipients),
            subject: MessageSubject::fromString('Saturday'),
            body: MessageBody::fromString('See you on Saturday?'),
            now: $now ?? new DateTimeImmutable('2026-12-21 10:00:00'),
        );
    }

    /**
     * @return list<string>
     */
    private static function recipients(int $count): array
    {
        return array_map(static fn (int $i): string => sprintf('660e8400-e29b-41d4-a716-%012d', $i), range(1, $count));
    }
}
