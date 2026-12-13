<?php

declare(strict_types=1);

namespace App\Tests\Domain\Guestbook\Unit\ValueObject;

use App\Domain\Guestbook\Exception\InvalidSignatureMessageException;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use PHPUnit\Framework\TestCase;

final class SignatureMessageTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Bravo pour le site', SignatureMessage::fromString('Bravo pour le site')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Bravo pour le site', SignatureMessage::fromString('  Bravo pour le site  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(4, mb_strlen(SignatureMessage::fromString(str_repeat('é', 4))->toString()));
        $this->assertSame(500, mb_strlen(SignatureMessage::fromString(str_repeat('é', 500))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSignatureMessageException::class);
        $this->expectExceptionMessage('The message cannot be empty.');

        SignatureMessage::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidSignatureMessageException::class);
        $this->expectExceptionMessage('The message must be at least 4 characters long.');

        SignatureMessage::fromString(str_repeat('a', 4 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSignatureMessageException::class);
        $this->expectExceptionMessage('The message must be at most 500 characters long.');

        SignatureMessage::fromString(str_repeat('a', 500 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(SignatureMessage::fromString('Bravo pour le site')->equals(SignatureMessage::fromString('Bravo pour le site')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(SignatureMessage::fromString('Bravo pour le site')->equals(SignatureMessage::fromString('Merci beaucoup')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Bravo pour le site', (string) SignatureMessage::fromString('Bravo pour le site'));
    }
}
