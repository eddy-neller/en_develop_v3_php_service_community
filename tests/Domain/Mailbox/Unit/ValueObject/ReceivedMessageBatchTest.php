<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\ValueObject;

use App\Domain\Mailbox\Exception\InvalidMessageBatchException;
use App\Domain\Mailbox\ValueObject\ReceivedMessageBatch;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use PHPUnit\Framework\TestCase;

final class ReceivedMessageBatchTest extends TestCase
{
    private const string FIRST = '550e8400-e29b-41d4-a716-446655440001';

    private const string SECOND = '550e8400-e29b-41d4-a716-446655440002';

    public function testOfKeepsTheIdsInOrder(): void
    {
        $batch = ReceivedMessageBatch::of([ReceivedMessageId::fromString(self::SECOND), ReceivedMessageId::fromString(self::FIRST)]);

        $this->assertSame([self::SECOND, self::FIRST], $batch->toStrings());
        $this->assertSame(self::SECOND, $batch->ids()[0]->toString());
    }

    public function testOfAcceptsThirtyMessages(): void
    {
        $this->assertCount(ReceivedMessageBatch::MAX_SIZE, ReceivedMessageBatch::of($this->ids(30))->ids());
    }

    public function testOfRefusesAnEmptyBatch(): void
    {
        $this->expectException(InvalidMessageBatchException::class);
        $this->expectExceptionMessage('Select at least one message.');

        ReceivedMessageBatch::of([]);
    }

    public function testOfRefusesMoreThanThirtyMessages(): void
    {
        $this->expectException(InvalidMessageBatchException::class);
        $this->expectExceptionMessage('You cannot select more than 30 messages at once.');

        ReceivedMessageBatch::of($this->ids(31));
    }

    public function testOfRefusesTheSameMessageTwice(): void
    {
        $this->expectException(InvalidMessageBatchException::class);
        $this->expectExceptionMessage('Each message can only be selected once.');

        ReceivedMessageBatch::of([ReceivedMessageId::fromString(self::FIRST), ReceivedMessageId::fromString(self::FIRST)]);
    }

    public function testEqualsComparesTheIdsInOrder(): void
    {
        $batch = ReceivedMessageBatch::of([ReceivedMessageId::fromString(self::FIRST), ReceivedMessageId::fromString(self::SECOND)]);

        $this->assertTrue($batch->equals(ReceivedMessageBatch::of([ReceivedMessageId::fromString(self::FIRST), ReceivedMessageId::fromString(self::SECOND)])));
        $this->assertFalse($batch->equals(ReceivedMessageBatch::of([ReceivedMessageId::fromString(self::SECOND), ReceivedMessageId::fromString(self::FIRST)])));
    }

    /**
     * @return list<ReceivedMessageId>
     */
    private function ids(int $count): array
    {
        return array_map(
            static fn (int $i): ReceivedMessageId => ReceivedMessageId::fromString(sprintf('550e8400-e29b-41d4-a716-%012d', $i)),
            range(1, $count),
        );
    }
}
