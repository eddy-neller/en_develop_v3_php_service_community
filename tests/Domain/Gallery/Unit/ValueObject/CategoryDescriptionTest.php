<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\ValueObject;

use App\Domain\Gallery\Exception\InvalidCategoryDescriptionException;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryDescriptionTest extends TestCase
{
    public function testFromStringTrimsTheDescription(): void
    {
        $this->assertSame('Vues de montagne.', CategoryDescription::fromString(' Vues de montagne. ')->toString());
        $this->assertSame('Ok', (string) CategoryDescription::fromString('Ok'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDescriptions(): iterable
    {
        yield 'blank' => ['   ', 'The description must be at least 2 characters long.'];
        yield 'too short' => ['A', 'The description must be at least 2 characters long.'];
        yield 'too long' => [str_repeat('a', 1001), 'The description must be at most 1000 characters long.'];
    }

    #[DataProvider('invalidDescriptions')]
    public function testFromStringRejectsAnInvalidDescription(string $description, string $message): void
    {
        $this->expectException(InvalidCategoryDescriptionException::class);
        $this->expectExceptionMessage($message);

        CategoryDescription::fromString($description);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(CategoryDescription::fromString('Vues')->equals(CategoryDescription::fromString('Vues ')));
        $this->assertFalse(CategoryDescription::fromString('Vues')->equals(CategoryDescription::fromString('Portraits')));
    }
}
