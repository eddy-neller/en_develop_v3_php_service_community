<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\ValueObject;

use App\Domain\News\Exception\InvalidCommentContentException;
use App\Domain\News\ValueObject\CommentContent;
use PHPUnit\Framework\TestCase;

final class CommentContentTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Great article!', CommentContent::fromString('Great article!')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Great article!', CommentContent::fromString('  Great article!  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(5, mb_strlen(CommentContent::fromString(str_repeat('é', 5))->toString()));
        $this->assertSame(1000, mb_strlen(CommentContent::fromString(str_repeat('é', 1000))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidCommentContentException::class);
        $this->expectExceptionMessage('The comment cannot be empty.');

        CommentContent::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidCommentContentException::class);
        $this->expectExceptionMessage('The comment must be at least 5 characters long.');

        CommentContent::fromString(str_repeat('a', 5 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidCommentContentException::class);
        $this->expectExceptionMessage('The comment must be at most 1000 characters long.');

        CommentContent::fromString(str_repeat('a', 1000 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(CommentContent::fromString('Great article!')->equals(CommentContent::fromString('Great article!')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(CommentContent::fromString('Great article!')->equals(CommentContent::fromString('Nice reading.')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Great article!', (string) CommentContent::fromString('Great article!'));
    }
}
