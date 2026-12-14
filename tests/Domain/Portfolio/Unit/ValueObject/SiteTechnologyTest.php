<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteTechnologyException;
use App\Domain\Portfolio\ValueObject\SiteTechnology;
use PHPUnit\Framework\TestCase;

final class SiteTechnologyTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('PHP, SQL, Javascript', SiteTechnology::fromString('PHP, SQL, Javascript')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('PHP, SQL, Javascript', SiteTechnology::fromString('  PHP, SQL, Javascript  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(SiteTechnology::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(200, mb_strlen(SiteTechnology::fromString(str_repeat('é', 200))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSiteTechnologyException::class);
        $this->expectExceptionMessage('The technology cannot be empty.');

        SiteTechnology::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidSiteTechnologyException::class);
        $this->expectExceptionMessage('The technology must be at least 2 characters long.');

        SiteTechnology::fromString(str_repeat('a', 2 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSiteTechnologyException::class);
        $this->expectExceptionMessage('The technology must be at most 200 characters long.');

        SiteTechnology::fromString(str_repeat('a', 200 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(SiteTechnology::fromString('PHP, SQL, Javascript')->equals(SiteTechnology::fromString('PHP, SQL, Javascript')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(SiteTechnology::fromString('PHP, SQL, Javascript')->equals(SiteTechnology::fromString('Autre valeur')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('PHP, SQL, Javascript', (string) SiteTechnology::fromString('PHP, SQL, Javascript'));
    }
}
