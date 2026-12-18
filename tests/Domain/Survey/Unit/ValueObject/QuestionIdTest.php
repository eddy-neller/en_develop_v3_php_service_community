<?php

declare(strict_types=1);

namespace App\Tests\Domain\Survey\Unit\ValueObject;

use App\Domain\SharedKernel\Exception\InvalidUuidException;
use App\Domain\Survey\ValueObject\QuestionId;
use PHPUnit\Framework\TestCase;

final class QuestionIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, QuestionId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        QuestionId::fromString('not-a-uuid');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(QuestionId::fromString(self::UUID)->equals(QuestionId::fromString(self::UUID)));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(QuestionId::fromString(self::UUID)->equals(QuestionId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) QuestionId::fromString(self::UUID));
    }
}
