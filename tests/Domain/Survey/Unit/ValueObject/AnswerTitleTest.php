<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\ValueObject;

use App\Domain\Survey\Exception\InvalidAnswerTitleException;
use App\Domain\Survey\ValueObject\AnswerTitle;
use PHPUnit\Framework\TestCase;

final class AnswerTitleTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('PHP', AnswerTitle::fromString('PHP')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('PHP', AnswerTitle::fromString('  PHP  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(AnswerTitle::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(100, mb_strlen(AnswerTitle::fromString(str_repeat('é', 100))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidAnswerTitleException::class);
        $this->expectExceptionMessage('The answer cannot be empty.');

        AnswerTitle::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidAnswerTitleException::class);
        $this->expectExceptionMessage('The answer must be at least 2 characters long.');

        AnswerTitle::fromString('a');
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidAnswerTitleException::class);
        $this->expectExceptionMessage('The answer must be at most 100 characters long.');

        AnswerTitle::fromString(str_repeat('a', 101));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(AnswerTitle::fromString('PHP')->equals(AnswerTitle::fromString('PHP')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(AnswerTitle::fromString('PHP')->equals(AnswerTitle::fromString('Python')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('PHP', (string) AnswerTitle::fromString('PHP'));
    }
}
