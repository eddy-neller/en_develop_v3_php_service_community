<?php

declare(strict_types=1);

namespace App\Tests\Domain\Gallery\Unit\ValueObject;

use App\Domain\Gallery\ValueObject\ImageId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class ImageIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, ImageId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        ImageId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(ImageId::fromString(self::UUID)->equals(ImageId::fromString(self::UUID)));
        $this->assertFalse(ImageId::fromString(self::UUID)->equals(ImageId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) ImageId::fromString(self::UUID));
    }
}
