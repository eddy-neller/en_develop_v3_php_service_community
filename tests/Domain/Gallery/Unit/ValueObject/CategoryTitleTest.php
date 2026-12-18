<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\ValueObject;

use App\Domain\Gallery\Exception\InvalidCategoryTitleException;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryTitleTest extends TestCase
{
    public function testFromStringTrimsTheTitle(): void
    {
        $this->assertSame('Paysages', CategoryTitle::fromString('  Paysages ')->toString());
        $this->assertSame('Paysages', (string) CategoryTitle::fromString('Paysages'));
    }

    public function testBoundsAreAccepted(): void
    {
        $this->assertSame('Ab', CategoryTitle::fromString('Ab')->toString());
        $this->assertSame(100, mb_strlen(CategoryTitle::fromString(str_repeat('é', 100))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidTitles(): iterable
    {
        yield 'empty' => ['  ', 'The title cannot be empty.'];
        yield 'too short' => ['A', 'The title must be at least 2 characters long.'];
        yield 'too long' => [str_repeat('a', 101), 'The title must be at most 100 characters long.'];
    }

    #[DataProvider('invalidTitles')]
    public function testFromStringRejectsAnInvalidTitle(string $title, string $message): void
    {
        $this->expectException(InvalidCategoryTitleException::class);
        $this->expectExceptionMessage($message);

        CategoryTitle::fromString($title);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(CategoryTitle::fromString('Paysages')->equals(CategoryTitle::fromString(' Paysages')));
        $this->assertFalse(CategoryTitle::fromString('Paysages')->equals(CategoryTitle::fromString('Portraits')));
    }
}
