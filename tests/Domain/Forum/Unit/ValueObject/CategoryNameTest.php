<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\Exception\InvalidCategoryNameException;
use App\Domain\Forum\ValueObject\CategoryName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryNameTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Annonces', CategoryName::fromString(' Annonces ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(CategoryName::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(100, mb_strlen(CategoryName::fromString(str_repeat('é', 100))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => ['   ', 'The name cannot be empty.'];
        yield 'too short' => [str_repeat('a', 1), 'The name must be at least 2 characters long.'];
        yield 'too long' => [str_repeat('a', 101), 'The name must be at most 100 characters long.'];
    }

    #[DataProvider('invalidValues')]
    public function testFromStringRejectsAnInvalidValue(string $value, string $message): void
    {
        $this->expectException(InvalidCategoryNameException::class);
        $this->expectExceptionMessage($message);

        CategoryName::fromString($value);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(CategoryName::fromString('Annonces')->equals(CategoryName::fromString('Annonces ')));
        $this->assertFalse(CategoryName::fromString('Annonces')->equals(CategoryName::fromString('Hors-sujet')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Annonces', (string) CategoryName::fromString('Annonces'));
    }
}
