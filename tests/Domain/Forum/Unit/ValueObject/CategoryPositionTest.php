<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\ValueObject;

use App\Domain\Forum\Exception\InvalidCategoryPositionException;
use App\Domain\Forum\ValueObject\CategoryPosition;
use PHPUnit\Framework\TestCase;

final class CategoryPositionTest extends TestCase
{
    public function testFromIntReturnsThePosition(): void
    {
        $this->assertSame(3, CategoryPosition::fromInt(3)->toInt());
    }

    public function testFirstIsOne(): void
    {
        $this->assertSame(1, CategoryPosition::first()->toInt());
    }

    public function testFromIntRejectsAPositionBelowOne(): void
    {
        $this->expectException(InvalidCategoryPositionException::class);
        $this->expectExceptionMessage('The position must be at least 1.');

        CategoryPosition::fromInt(0);
    }

    public function testAtMostKeepsAPositionInsideTheSiblings(): void
    {
        $this->assertSame(2, CategoryPosition::fromInt(2)->atMost(4)->toInt());
    }

    public function testAtMostBringsAPositionBackToTheLastPlace(): void
    {
        $this->assertSame(4, CategoryPosition::fromInt(9)->atMost(4)->toInt());
    }

    public function testAtMostNeverGoesBelowTheFirstPlace(): void
    {
        $this->assertSame(1, CategoryPosition::fromInt(3)->atMost(0)->toInt());
    }

    public function testEqualsComparesTheValue(): void
    {
        $this->assertTrue(CategoryPosition::fromInt(2)->equals(CategoryPosition::fromInt(2)));
        $this->assertFalse(CategoryPosition::fromInt(2)->equals(CategoryPosition::fromInt(3)));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('2', (string) CategoryPosition::fromInt(2));
    }
}
