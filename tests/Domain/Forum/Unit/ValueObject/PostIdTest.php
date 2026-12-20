<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\ValueObject\PostId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class PostIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440102';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440202';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, PostId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        PostId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(PostId::fromString(self::UUID)->equals(PostId::fromString(self::UUID)));
        $this->assertFalse(PostId::fromString(self::UUID)->equals(PostId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) PostId::fromString(self::UUID));
    }
}
