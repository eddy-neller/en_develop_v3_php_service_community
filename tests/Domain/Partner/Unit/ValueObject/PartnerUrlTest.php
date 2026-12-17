<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\ValueObject;

use App\Domain\Partner\Exception\InvalidPartnerUrlException;
use App\Domain\Partner\ValueObject\PartnerUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PartnerUrlTest extends TestCase
{
    public function testFromStringReturnsTheValue(): void
    {
        $this->assertSame('http://www.rfaradio.fr', PartnerUrl::fromString('http://www.rfaradio.fr')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('https://www.nasdy.fr', PartnerUrl::fromString('  https://www.nasdy.fr  ')->toString());
    }

    public function testFromStringAcceptsAPath(): void
    {
        $this->assertSame('http://www2.univ-ag.fr/lp-TDI', PartnerUrl::fromString('http://www2.univ-ag.fr/lp-TDI')->toString());
    }

    public function testFromStringThrowsWhenEmpty(): void
    {
        $this->expectException(InvalidPartnerUrlException::class);
        $this->expectExceptionMessage('The url cannot be empty.');

        PartnerUrl::fromString('   ');
    }

    public function testFromStringThrowsWhenTooShort(): void
    {
        $this->expectException(InvalidPartnerUrlException::class);
        $this->expectExceptionMessage('The url must be at least 10 characters long.');

        PartnerUrl::fromString('http://a.');
    }

    public function testFromStringThrowsWhenTooLong(): void
    {
        $this->expectException(InvalidPartnerUrlException::class);
        $this->expectExceptionMessage('The url must be at most 100 characters long.');

        PartnerUrl::fromString('https://www.example.com/' . str_repeat('a', 100));
    }

    #[DataProvider('invalidUrls')]
    public function testFromStringThrowsWhenNotAWebAddressOnADomain(string $url): void
    {
        $this->expectException(InvalidPartnerUrlException::class);
        $this->expectExceptionMessage('The url must be an absolute http or https URL with a domain name.');

        PartnerUrl::fromString($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'no scheme' => ['www.rfaradio.fr'];
        yield 'ftp' => ['ftp://www.rfaradio.fr'];
        yield 'javascript' => ['javascript://alert(1)'];
        yield 'localhost' => ['http://localhost/partner'];
        yield 'ip address' => ['http://192.168.1.10'];
    }

    public function testEqualsReturnsTrueForSameValue(): void
    {
        $this->assertTrue(PartnerUrl::fromString('http://www.rfaradio.fr')->equals(PartnerUrl::fromString('http://www.rfaradio.fr')));
    }

    public function testEqualsReturnsFalseForDifferentValue(): void
    {
        $this->assertFalse(PartnerUrl::fromString('http://www.rfaradio.fr')->equals(PartnerUrl::fromString('http://www.nasdy.fr')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('http://www.rfaradio.fr', (string) PartnerUrl::fromString('http://www.rfaradio.fr'));
    }
}
