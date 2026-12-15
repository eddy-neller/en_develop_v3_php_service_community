<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteDescriptionException;
use App\Domain\Portfolio\ValueObject\SiteDescription;
use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;
use PHPUnit\Framework\TestCase;

final class SiteDescriptionTest extends TestCase
{
    public function testFromTranslationsKeepsEveryLocale(): void
    {
        $value = SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $value->toArray());
    }

    public function testTranslateFallsBackToTheDefaultLocale(): void
    {
        $value = SiteDescription::fromTranslations(['en' => 'Developer']);

        $this->assertSame('Developer', $value->translate('fr'));
    }

    public function testTranslateReturnsTheRequestedLocale(): void
    {
        $value = SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame('Développeur', $value->translate('fr'));
    }

    public function testFromTranslationsAcceptsTheBounds(): void
    {
        $value = SiteDescription::fromTranslations(['en' => str_repeat('é', 2), 'fr' => str_repeat('é', 1000)]);

        $this->assertSame(2, mb_strlen($value->translate('en')));
        $this->assertSame(1000, mb_strlen($value->translate('fr')));
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooShort(): void
    {
        $this->expectException(InvalidSiteDescriptionException::class);
        $this->expectExceptionMessage('The "fr" description must be at least 2 characters long.');

        SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => str_repeat('a', 2 - 1)]);
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooLong(): void
    {
        $this->expectException(InvalidSiteDescriptionException::class);
        $this->expectExceptionMessage('The "en" description must be at most 1000 characters long.');

        SiteDescription::fromTranslations(['en' => str_repeat('a', 1000 + 1)]);
    }

    public function testFromTranslationsRequiresTheDefaultLocale(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "en" translation is required.');

        SiteDescription::fromTranslations(['fr' => 'Développeur']);
    }

    public function testEqualsReturnsTrueForSameTranslations(): void
    {
        $this->assertTrue(
            SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])
                ->equals(SiteDescription::fromTranslations(['fr' => 'Développeur', 'en' => 'Developer'])),
        );
    }

    public function testEqualsReturnsFalseForDifferentTranslations(): void
    {
        $this->assertFalse(
            SiteDescription::fromTranslations(['en' => 'Developer'])
                ->equals(SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])),
        );
    }

    public function testToStringCastsToTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', (string) SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']));
    }

    public function testToStringReturnsTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', SiteDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])->toString());
    }
}
