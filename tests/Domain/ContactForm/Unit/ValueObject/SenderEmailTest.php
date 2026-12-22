<?php

declare(strict_types=1);

namespace App\Tests\Domain\ContactForm\Unit\ValueObject;

use App\Domain\ContactForm\Exception\InvalidSenderEmailException;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use PHPUnit\Framework\TestCase;

final class SenderEmailTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('ada@example.com', SenderEmail::fromString('ada@example.com')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('ada@example.com', SenderEmail::fromString('  ada@example.com  ')->toString());
    }

    public function testFromStringAcceptsTheMaximumLength(): void
    {
        // Partie locale bornée à 64 caractères, chaque label du domaine à 63 : l'adresse s'allonge
        // par un label de plus.
        $address = 'ada@' . str_repeat('a', 50) . '.' . str_repeat('b', 100 - strlen('ada@.') - 50 - strlen('.com')) . '.com';

        $this->assertSame($address, SenderEmail::fromString($address)->toString());
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSenderEmailException::class);
        $this->expectExceptionMessage('The email cannot be empty.');

        SenderEmail::fromString('   ');
    }

    public function testFromStringThrowsWhenMalformed(): void
    {
        $this->expectException(InvalidSenderEmailException::class);
        $this->expectExceptionMessage('The email is not valid.');

        SenderEmail::fromString('not-an-email');
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSenderEmailException::class);
        $this->expectExceptionMessage('The email must be at most 100 characters long.');

        SenderEmail::fromString('ada@' . str_repeat('a', 50) . '.' . str_repeat('b', 101 - strlen('ada@.') - 50 - strlen('.com')) . '.com');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(SenderEmail::fromString('ada@example.com')->equals(SenderEmail::fromString('ada@example.com')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(SenderEmail::fromString('ada@example.com')->equals(SenderEmail::fromString('alan@example.com')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('ada@example.com', (string) SenderEmail::fromString('ada@example.com'));
    }
}
