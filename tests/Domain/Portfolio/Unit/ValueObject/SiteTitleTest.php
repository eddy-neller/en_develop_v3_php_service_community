<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteTitleException;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use PHPUnit\Framework\TestCase;

final class SiteTitleTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Concours Outremer', SiteTitle::fromString('Concours Outremer')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Concours Outremer', SiteTitle::fromString('  Concours Outremer  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(SiteTitle::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(100, mb_strlen(SiteTitle::fromString(str_repeat('é', 100))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidSiteTitleException::class);
        $this->expectExceptionMessage('The title cannot be empty.');

        SiteTitle::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidSiteTitleException::class);
        $this->expectExceptionMessage('The title must be at least 2 characters long.');

        SiteTitle::fromString(str_repeat('a', 2 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidSiteTitleException::class);
        $this->expectExceptionMessage('The title must be at most 100 characters long.');

        SiteTitle::fromString(str_repeat('a', 100 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(SiteTitle::fromString('Concours Outremer')->equals(SiteTitle::fromString('Concours Outremer')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(SiteTitle::fromString('Concours Outremer')->equals(SiteTitle::fromString('Autre valeur')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Concours Outremer', (string) SiteTitle::fromString('Concours Outremer'));
    }
}
