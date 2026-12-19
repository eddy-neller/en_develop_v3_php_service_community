<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\ValueObject;

use App\Domain\News\ValueObject\ArticleId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class ArticleIdTest extends TestCase
{
    private const string UUID = '550e8400-e29b-41d4-a716-446655440000';

    private const string OTHER_UUID = '550e8400-e29b-41d4-a716-446655440001';

    public function testFromStringReturnsTheUuid(): void
    {
        $this->assertSame(self::UUID, ArticleId::fromString(self::UUID)->toString());
    }

    public function testFromStringRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUuidException::class);

        ArticleId::fromString('not-a-uuid');
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(ArticleId::fromString(self::UUID)->equals(ArticleId::fromString(self::UUID)));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(ArticleId::fromString(self::UUID)->equals(ArticleId::fromString(self::OTHER_UUID)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame(self::UUID, (string) ArticleId::fromString(self::UUID));
    }
}
