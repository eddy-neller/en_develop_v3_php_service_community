<?php

declare(strict_types=1);

namespace App\Tests\Domain\ContactForm\Unit\ValueObject;

use App\Domain\ContactForm\Exception\InvalidMessageBodyException;
use App\Domain\ContactForm\ValueObject\MessageBody;
use PHPUnit\Framework\TestCase;

final class MessageBodyTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Bonjour, une question sur le site.', MessageBody::fromString('Bonjour, une question sur le site.')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Bonjour, une question sur le site.', MessageBody::fromString('  Bonjour, une question sur le site.  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(10, mb_strlen(MessageBody::fromString(str_repeat('é', 10))->toString()));
        $this->assertSame(1000, mb_strlen(MessageBody::fromString(str_repeat('é', 1000))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidMessageBodyException::class);
        $this->expectExceptionMessage('The message cannot be empty.');

        MessageBody::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidMessageBodyException::class);
        $this->expectExceptionMessage('The message must be at least 10 characters long.');

        MessageBody::fromString(str_repeat('a', 10 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidMessageBodyException::class);
        $this->expectExceptionMessage('The message must be at most 1000 characters long.');

        MessageBody::fromString(str_repeat('a', 1000 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(MessageBody::fromString('Bonjour, une question sur le site.')->equals(MessageBody::fromString('Bonjour, une question sur le site.')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(MessageBody::fromString('Bonjour, une question sur le site.')->equals(MessageBody::fromString('Bonjour, une remarque sur le site.')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Bonjour, une question sur le site.', (string) MessageBody::fromString('Bonjour, une question sur le site.'));
    }
}
