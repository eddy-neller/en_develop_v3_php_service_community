<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\ValueObject;

use App\Domain\Mailbox\Exception\InvalidMessageBodyException;
use App\Domain\Mailbox\ValueObject\MessageBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageBodyTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('See you on Saturday', MessageBody::fromString(' See you on Saturday ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(5, mb_strlen(MessageBody::fromString(str_repeat('é', 5))->toString()));
        $this->assertSame(1000, mb_strlen(MessageBody::fromString(str_repeat('é', 1000))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => ['   ', 'The message cannot be empty.'];
        yield 'too short' => [str_repeat('a', 4), 'The message must be at least 5 characters long.'];
        yield 'too long' => [str_repeat('a', 1001), 'The message must be at most 1000 characters long.'];
    }

    #[DataProvider('invalidValues')]
    public function testFromStringRejectsAnInvalidValue(string $value, string $message): void
    {
        $this->expectException(InvalidMessageBodyException::class);
        $this->expectExceptionMessage($message);

        MessageBody::fromString($value);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(MessageBody::fromString('See you on Saturday')->equals(MessageBody::fromString('See you on Saturday ')));
        $this->assertFalse(MessageBody::fromString('See you on Saturday')->equals(MessageBody::fromString('Something else')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('See you on Saturday', (string) MessageBody::fromString('See you on Saturday'));
    }
}
