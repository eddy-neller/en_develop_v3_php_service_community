<?php

declare(strict_types=1);

namespace App\Tests\Domain\Jukebox\Unit\ValueObject;

use App\Domain\Jukebox\ValueObject\SongOwnerId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class SongOwnerIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, SongOwnerId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        SongOwnerId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(SongOwnerId::fromString(self::UUID)->equals(SongOwnerId::fromString(self::UUID)));
        $this->assertFalse(SongOwnerId::fromString(self::UUID)->equals(SongOwnerId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) SongOwnerId::fromString(self::UUID));
    }
}
