<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\ValueObject;

use App\Domain\Partner\Exception\InvalidPartnerTitleException;
use App\Domain\Partner\ValueObject\PartnerTitle;
use PHPUnit\Framework\TestCase;

final class PartnerTitleTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('Concours Outremer', PartnerTitle::fromString('Concours Outremer')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('Concours Outremer', PartnerTitle::fromString('  Concours Outremer  ')->toString());
    }

    public function testFromStringAcceptsTheBounds(): void
    {
        $this->assertSame(2, mb_strlen(PartnerTitle::fromString(str_repeat('é', 2))->toString()));
        $this->assertSame(100, mb_strlen(PartnerTitle::fromString(str_repeat('é', 100))->toString()));
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidPartnerTitleException::class);
        $this->expectExceptionMessage('The title cannot be empty.');

        PartnerTitle::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidPartnerTitleException::class);
        $this->expectExceptionMessage('The title must be at least 2 characters long.');

        PartnerTitle::fromString(str_repeat('a', 2 - 1));
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidPartnerTitleException::class);
        $this->expectExceptionMessage('The title must be at most 100 characters long.');

        PartnerTitle::fromString(str_repeat('a', 100 + 1));
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(PartnerTitle::fromString('Concours Outremer')->equals(PartnerTitle::fromString('Concours Outremer')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(PartnerTitle::fromString('Concours Outremer')->equals(PartnerTitle::fromString('Autre valeur')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('Concours Outremer', (string) PartnerTitle::fromString('Concours Outremer'));
    }
}
