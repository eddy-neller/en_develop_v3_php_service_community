<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\ValueObject;

use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class CategoryIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, CategoryId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        CategoryId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(CategoryId::fromString(self::UUID)->equals(CategoryId::fromString(self::UUID)));
        $this->assertFalse(CategoryId::fromString(self::UUID)->equals(CategoryId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) CategoryId::fromString(self::UUID));
    }
}
