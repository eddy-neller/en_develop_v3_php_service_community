<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\ValueObject;

use App\Domain\Survey\Exception\InvalidQuestionTitleException;
use App\Domain\Survey\ValueObject\QuestionTitle;
use PHPUnit\Framework\TestCase;

final class QuestionTitleTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Quel est votre langage préféré ?', QuestionTitle::fromString('Quel est votre langage préféré ?')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Quel est votre langage préféré ?', QuestionTitle::fromString('  Quel est votre langage préféré ?  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(QuestionTitle::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(100, mb_strlen(QuestionTitle::fromString(str_repeat('é', 100))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidQuestionTitleException::class);
        $this->expectExceptionMessage('The title cannot be empty.');

        QuestionTitle::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidQuestionTitleException::class);
        $this->expectExceptionMessage('The title must be at least 2 characters long.');

        QuestionTitle::fromString('a');
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidQuestionTitleException::class);
        $this->expectExceptionMessage('The title must be at most 100 characters long.');

        QuestionTitle::fromString(str_repeat('a', 101));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(QuestionTitle::fromString('Quel est votre langage préféré ?')->equals(QuestionTitle::fromString('Quel est votre langage préféré ?')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(QuestionTitle::fromString('Quel est votre langage préféré ?')->equals(QuestionTitle::fromString('Autre question')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Quel est votre langage préféré ?', (string) QuestionTitle::fromString('Quel est votre langage préféré ?'));
    }
}
