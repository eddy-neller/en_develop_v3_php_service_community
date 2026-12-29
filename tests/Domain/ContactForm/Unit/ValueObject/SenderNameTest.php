<?php

declare(strict_types=1);

namespace App\Tests\Domain\ContactForm\Unit\ValueObject;

use App\Domain\ContactForm\Exception\InvalidSenderNameException;
use App\Domain\ContactForm\ValueObject\SenderName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SenderNameTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Ada Lovelace', SenderName::fromString('Ada Lovelace')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Ada Lovelace', SenderName::fromString('  Ada Lovelace  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(SenderName::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(50, mb_strlen(SenderName::fromString(str_repeat('é', 50))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSenderNameException::class);
        $this->expectExceptionMessage('The name cannot be empty.');

        SenderName::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidSenderNameException::class);
        $this->expectExceptionMessage('The name must be at least 2 characters long.');

        SenderName::fromString(str_repeat('a', 2 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSenderNameException::class);
        $this->expectExceptionMessage('The name must be at most 50 characters long.');

        SenderName::fromString(str_repeat('a', 50 + 1));
    }

    /**
     * Un retour à la ligne ajouterait un en-tête à l'e-mail. En fin de texte, il est retiré avec les espaces.
     */
    #[DataProvider('provideLineBreaks')]
    public function testFromStringThrowsWhenOnSeveralLines(string $lineBreak): void
    {
        $this->assertSame('Ada Lovelace', SenderName::fromString("Ada Lovelace\r\n")->toString());

        $this->expectException(InvalidSenderNameException::class);
        $this->expectExceptionMessage('The name must fit on one line.');

        SenderName::fromString('Ada Lovelace' . $lineBreak . 'Bcc: bob@example.com');
    }

    public static function provideLineBreaks(): iterable
    {
        yield 'unix' => ["\n"];
        yield 'windows' => ["\r\n"];
        yield 'carriage return' => ["\r"];
        yield 'unicode line separator' => ["\u{2028}"];
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(SenderName::fromString('Ada Lovelace')->equals(SenderName::fromString('Ada Lovelace')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(SenderName::fromString('Ada Lovelace')->equals(SenderName::fromString('Alan Turing')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Ada Lovelace', (string) SenderName::fromString('Ada Lovelace'));
    }
}
