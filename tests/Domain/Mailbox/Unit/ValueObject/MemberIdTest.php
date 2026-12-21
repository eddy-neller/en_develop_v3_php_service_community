<?php

declare(strict_types=1);

namespace App\Tests\Domain\Mailbox\Unit\ValueObject;

use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class MemberIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, MemberId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        MemberId::fromString('not-a-uuid');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(MemberId::fromString(self::UUID)->equals(MemberId::fromString(self::UUID)));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(MemberId::fromString(self::UUID)->equals(MemberId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) MemberId::fromString(self::UUID));
    }
}
