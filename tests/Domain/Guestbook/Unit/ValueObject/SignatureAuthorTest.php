<?php

declare(strict_types=1);

namespace App\Tests\Domain\Guestbook\Unit\ValueObject;

use App\Domain\Guestbook\Exception\InvalidSignatureAuthorException;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use PHPUnit\Framework\TestCase;

final class SignatureAuthorTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Eddy', SignatureAuthor::fromString('Eddy')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Eddy', SignatureAuthor::fromString('  Eddy  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(SignatureAuthor::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(40, mb_strlen(SignatureAuthor::fromString(str_repeat('é', 40))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSignatureAuthorException::class);
        $this->expectExceptionMessage('The author cannot be empty.');

        SignatureAuthor::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidSignatureAuthorException::class);
        $this->expectExceptionMessage('The author must be at least 2 characters long.');

        SignatureAuthor::fromString(str_repeat('a', 2 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSignatureAuthorException::class);
        $this->expectExceptionMessage('The author must be at most 40 characters long.');

        SignatureAuthor::fromString(str_repeat('a', 40 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(SignatureAuthor::fromString('Eddy')->equals(SignatureAuthor::fromString('Eddy')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(SignatureAuthor::fromString('Eddy')->equals(SignatureAuthor::fromString('Livre')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Eddy', (string) SignatureAuthor::fromString('Eddy'));
    }
}
