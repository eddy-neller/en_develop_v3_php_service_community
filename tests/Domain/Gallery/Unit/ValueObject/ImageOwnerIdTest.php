<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\ValueObject;

use App\Domain\Gallery\ValueObject\ImageOwnerId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class ImageOwnerIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, ImageOwnerId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        ImageOwnerId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(ImageOwnerId::fromString(self::UUID)->equals(ImageOwnerId::fromString(self::UUID)));
        $this->assertFalse(ImageOwnerId::fromString(self::UUID)->equals(ImageOwnerId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) ImageOwnerId::fromString(self::UUID));
    }
}
