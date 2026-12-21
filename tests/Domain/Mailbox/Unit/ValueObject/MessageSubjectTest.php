<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\ValueObject;

use App\Domain\Mailbox\Exception\InvalidMessageSubjectException;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageSubjectTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Hello there', MessageSubject::fromString(' Hello there ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(5, mb_strlen(MessageSubject::fromString(str_repeat('é', 5))->toString()));
        $this->assertSame(80, mb_strlen(MessageSubject::fromString(str_repeat('é', 80))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => ['   ', 'The subject cannot be empty.'];
        yield 'too short' => [str_repeat('a', 4), 'The subject must be at least 5 characters long.'];
        yield 'too long' => [str_repeat('a', 81), 'The subject must be at most 80 characters long.'];
    }

    #[DataProvider('invalidValues')]
    public function testFromStringRejectsAnInvalidValue(string $value, string $message): void
    {
        $this->expectException(InvalidMessageSubjectException::class);
        $this->expectExceptionMessage($message);

        MessageSubject::fromString($value);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(MessageSubject::fromString('Hello there')->equals(MessageSubject::fromString('Hello there ')));
        $this->assertFalse(MessageSubject::fromString('Hello there')->equals(MessageSubject::fromString('Something else')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Hello there', (string) MessageSubject::fromString('Hello there'));
    }
}
