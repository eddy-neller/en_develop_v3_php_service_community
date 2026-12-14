<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteDateException;
use App\Domain\Portfolio\ValueObject\SiteDate;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteDateTest extends TestCase
{
    public function testFromStringReturnsTheDay(): void
    {
        $this->assertSame('2011-03-31', SiteDate::fromString('2011-03-31')->toString());
    }

    public function testFromStringTrimsTheValue(): void
    {
        $this->assertSame('2011-03-31', SiteDate::fromString(' 2011-03-31 ')->toString());
    }

    #[DataProvider('invalidDates')]
    public function testFromStringThrowsOnAnInvalidDate(string $value): void
    {
        $this->expectException(InvalidSiteDateException::class);
        $this->expectExceptionMessage(sprintf('The date "%s" is not a valid YYYY-MM-DD date.', $value));

        SiteDate::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'empty' => [''];
        yield 'with a time' => ['2011-03-31 10:00:00'];
        yield 'french format' => ['31/03/2011'];
        yield 'day overflow' => ['2011-02-30'];
    }

    public function testFromDateTimeDropsTheTime(): void
    {
        $this->assertSame('2011-03-31', SiteDate::fromDateTime(new DateTimeImmutable('2011-03-31 18:30:00'))->toString());
    }

    public function testToDateTimeIsMidnightOfTheDay(): void
    {
        $this->assertSame('2011-03-31 00:00:00', SiteDate::fromString('2011-03-31')->toDateTime()->format('Y-m-d H:i:s'));
    }

    public function testEqualsReturnsTrueForSameDay(): void
    {
        $this->assertTrue(SiteDate::fromString('2011-03-31')->equals(SiteDate::fromString('2011-03-31')));
    }

    public function testEqualsReturnsFalseForDifferentDay(): void
    {
        $this->assertFalse(SiteDate::fromString('2011-03-31')->equals(SiteDate::fromString('2011-04-01')));
    }

    public function testToStringCastsToString(): void
    {
        $this->assertSame('2011-03-31', (string) SiteDate::fromString('2011-03-31'));
    }
}
