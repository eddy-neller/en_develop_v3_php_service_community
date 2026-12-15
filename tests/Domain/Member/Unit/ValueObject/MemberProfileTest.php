<?php

declare(strict_types=1);

namespace App\Tests\Domain\Member\Unit\ValueObject;

use App\Domain\Member\Exception\InvalidMemberProfileException;
use App\Domain\Member\ValueObject\MemberProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MemberProfileTest extends TestCase
{
    public function testFromArrayTrimsAndTreatsBlankAsUnset(): void
    {
        $profile = MemberProfile::fromArray(['city' => '  Paris ', 'job' => '   ', 'quote' => '']);

        $this->assertSame('Paris', $profile->getCity());
        $this->assertNull($profile->getJob());
        $this->assertNull($profile->getQuote());
        $this->assertNull($profile->getSignature());
    }

    public static function provideLengthBounds(): iterable
    {
        foreach (MemberProfile::LENGTHS as $field => [$min, $max]) {
            yield $field . ' too short' => [$field, str_repeat('a', $min - 1)];
            yield $field . ' too long' => [$field, str_repeat('a', $max + 1)];
        }
    }

    #[DataProvider('provideLengthBounds')]
    public function testFromArrayEnforcesTheLengthOfEachField(string $field, string $value): void
    {
        $this->expectException(InvalidMemberProfileException::class);

        MemberProfile::fromArray([$field => 'website' === $field ? 'https://' . $value : $value]);
    }

    public function testFromArrayCountsCharactersNotBytes(): void
    {
        $this->assertSame(str_repeat('é', 30), MemberProfile::fromArray(['city' => str_repeat('é', 30)])->getCity());
    }

    public static function provideInvalidWebsites(): iterable
    {
        yield 'not an url' => ['not an url'];
        yield 'ftp' => ['ftp://example.com'];
        yield 'no tld' => ['http://localhost'];
        yield 'script' => ['javascript:alert(1)'];
    }

    #[DataProvider('provideInvalidWebsites')]
    public function testFromArrayRejectsANonWebWebsite(string $website): void
    {
        $this->expectException(InvalidMemberProfileException::class);

        MemberProfile::fromArray(['website' => $website]);
    }

    public function testWithReplacesOnlyTheGivenFieldsAndEmptyClears(): void
    {
        $profile = MemberProfile::fromArray(['city' => 'Paris', 'job' => 'Dev', 'quote' => 'Carpe diem']);

        $changed = $profile->with(['city' => 'Lyon', 'job' => '', 'quote' => null, 'unknown' => 'x']);

        $this->assertSame('Lyon', $changed->getCity());
        $this->assertNull($changed->getJob());
        $this->assertSame('Carpe diem', $changed->getQuote());
        $this->assertSame('Paris', $profile->getCity(), 'immutable');
    }

    public function testEquals(): void
    {
        $this->assertTrue(MemberProfile::fromArray(['city' => 'Paris'])->equals(MemberProfile::fromArray(['city' => ' Paris'])));
        $this->assertFalse(MemberProfile::fromArray(['city' => 'Paris'])->equals(MemberProfile::empty()));
    }
}
