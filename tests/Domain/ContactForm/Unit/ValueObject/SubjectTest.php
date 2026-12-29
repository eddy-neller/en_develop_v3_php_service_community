<?php

declare(strict_types=1);

namespace App\Tests\Domain\ContactForm\Unit\ValueObject;

use App\Domain\ContactForm\Exception\InvalidSubjectException;
use App\Domain\ContactForm\ValueObject\Subject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SubjectTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Une question', Subject::fromString('Une question')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Une question', Subject::fromString('  Une question  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(5, mb_strlen(Subject::fromString(str_repeat('é', 5))->toString()));
        $this->assertSame(100, mb_strlen(Subject::fromString(str_repeat('é', 100))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSubjectException::class);
        $this->expectExceptionMessage('The subject cannot be empty.');

        Subject::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidSubjectException::class);
        $this->expectExceptionMessage('The subject must be at least 5 characters long.');

        Subject::fromString(str_repeat('a', 5 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSubjectException::class);
        $this->expectExceptionMessage('The subject must be at most 100 characters long.');

        Subject::fromString(str_repeat('a', 100 + 1));
    }

    /**
     * Un retour à la ligne ajouterait un en-tête à l'e-mail. En fin de texte, il est retiré avec les espaces.
     */
    #[DataProvider('provideLineBreaks')]
    public function testFromStringThrowsWhenOnSeveralLines(string $lineBreak): void
    {
        $this->assertSame('Ada Lovelace', Subject::fromString("Ada Lovelace\r\n")->toString());

        $this->expectException(InvalidSubjectException::class);
        $this->expectExceptionMessage('The subject must fit on one line.');

        Subject::fromString('Ada Lovelace' . $lineBreak . 'Bcc: bob@example.com');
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
        $this->assertTrue(Subject::fromString('Une question')->equals(Subject::fromString('Une question')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(Subject::fromString('Une question')->equals(Subject::fromString('Une remarque')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Une question', (string) Subject::fromString('Une question'));
    }
}
