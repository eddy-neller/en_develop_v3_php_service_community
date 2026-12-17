<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\ValueObject;

use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class PartnerOwnerIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, PartnerOwnerId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        PartnerOwnerId::fromString('not-a-uuid');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(PartnerOwnerId::fromString(self::UUID)->equals(PartnerOwnerId::fromString(self::UUID)));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(PartnerOwnerId::fromString(self::UUID)->equals(PartnerOwnerId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) PartnerOwnerId::fromString(self::UUID));
    }
}
