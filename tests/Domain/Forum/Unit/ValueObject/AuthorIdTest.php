<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class AuthorIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440103';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440203';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, AuthorId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        AuthorId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(AuthorId::fromString(self::UUID)->equals(AuthorId::fromString(self::UUID)));
        $this->assertFalse(AuthorId::fromString(self::UUID)->equals(AuthorId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) AuthorId::fromString(self::UUID));
    }
}
