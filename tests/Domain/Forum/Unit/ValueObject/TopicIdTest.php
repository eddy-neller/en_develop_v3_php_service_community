<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\ValueObject\TopicId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class TopicIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440101';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440201';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, TopicId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        TopicId::fromString('not-a-uuid');
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(TopicId::fromString(self::UUID)->equals(TopicId::fromString(self::UUID)));
        $this->assertFalse(TopicId::fromString(self::UUID)->equals(TopicId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) TopicId::fromString(self::UUID));
    }
}
