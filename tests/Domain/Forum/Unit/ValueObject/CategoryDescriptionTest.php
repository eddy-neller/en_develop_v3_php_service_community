<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\Exception\InvalidCategoryDescriptionException;
use App\Domain\Forum\ValueObject\CategoryDescription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryDescriptionTest extends TestCase
{
    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Les nouvelles du site.', CategoryDescription::fromString(' Les nouvelles du site. ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(CategoryDescription::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(200, mb_strlen(CategoryDescription::fromString(str_repeat('é', 200))->toString()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'blank' => ['   ', 'The description must be at least 2 characters long.'];
        yield 'too short' => [str_repeat('a', 1), 'The description must be at least 2 characters long.'];
        yield 'too long' => [str_repeat('a', 201), 'The description must be at most 200 characters long.'];
    }

    #[DataProvider('invalidValues')]
    public function testFromStringRejectsAnInvalidValue(string $value, string $message): void
    {
        $this->expectException(InvalidCategoryDescriptionException::class);
        $this->expectExceptionMessage($message);

        CategoryDescription::fromString($value);
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(CategoryDescription::fromString('Les nouvelles du site.')->equals(CategoryDescription::fromString('Les nouvelles du site. ')));
        $this->assertFalse(CategoryDescription::fromString('Les nouvelles du site.')->equals(CategoryDescription::fromString('Tout le reste.')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Les nouvelles du site.', (string) CategoryDescription::fromString('Les nouvelles du site.'));
    }
}
