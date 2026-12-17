<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\ValueObject;

use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class PartnerIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, PartnerId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        PartnerId::fromString('not-a-uuid');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(PartnerId::fromString(self::UUID)->equals(PartnerId::fromString(self::UUID)));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(PartnerId::fromString(self::UUID)->equals(PartnerId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) PartnerId::fromString(self::UUID));
    }
}
