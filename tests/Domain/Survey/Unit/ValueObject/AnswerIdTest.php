<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\ValueObject;

use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Domain\Survey\ValueObject\AnswerId;
use PHPUnit\Framework\TestCase;

final class AnswerIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, AnswerId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        AnswerId::fromString('not-a-uuid');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(AnswerId::fromString(self::UUID)->equals(AnswerId::fromString(self::UUID)));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(AnswerId::fromString(self::UUID)->equals(AnswerId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) AnswerId::fromString(self::UUID));
    }
}
