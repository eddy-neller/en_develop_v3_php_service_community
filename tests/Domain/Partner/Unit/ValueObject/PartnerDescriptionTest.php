<?php

declare(strict_types=1);

namespace App\Tests\Domain\Partner\Unit\ValueObject;

use App\Domain\Partner\Exception\InvalidPartnerDescriptionException;
use App\Domain\Partner\ValueObject\PartnerDescription;
use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;
use PHPUnit\Framework\TestCase;

final class PartnerDescriptionTest extends TestCase
{
    public function testFromTranslationsKeepsEveryLocale(): void
    {
        $value = PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $value->toArray());
    }

    public function testTranslateFallsBackToTheDefaultLocale(): void
    {
        $value = PartnerDescription::fromTranslations(['en' => 'Developer']);

        $this->assertSame('Developer', $value->translate('fr'));
    }

    public function testTranslateReturnsTheRequestedLocale(): void
    {
        $value = PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame('Développeur', $value->translate('fr'));
    }

    public function testFromTranslationsAcceptsTheBounds(): void
    {
        $value = PartnerDescription::fromTranslations(['en' => str_repeat('é', 2), 'fr' => str_repeat('é', 1000)]);

        $this->assertSame(2, mb_strlen($value->translate('en')));
        $this->assertSame(1000, mb_strlen($value->translate('fr')));
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooShort(): void
    {
        $this->expectException(InvalidPartnerDescriptionException::class);
        $this->expectExceptionMessage('The "fr" description must be at least 2 characters long.');

        PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => str_repeat('a', 2 - 1)]);
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooLong(): void
    {
        $this->expectException(InvalidPartnerDescriptionException::class);
        $this->expectExceptionMessage('The "en" description must be at most 1000 characters long.');

        PartnerDescription::fromTranslations(['en' => str_repeat('a', 1000 + 1)]);
    }

    public function testFromTranslationsRequiresTheDefaultLocale(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "en" translation is required.');

        PartnerDescription::fromTranslations(['fr' => 'Développeur']);
    }

    public function testEqualsReturnsTrueForSameTranslations(): void
    {
        $this->assertTrue(
            PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])
                ->equals(PartnerDescription::fromTranslations(['fr' => 'Développeur', 'en' => 'Developer'])),
        );
    }

    public function testEqualsReturnsFalseForDifferentTranslations(): void
    {
        $this->assertFalse(
            PartnerDescription::fromTranslations(['en' => 'Developer'])
                ->equals(PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])),
        );
    }

    public function testToStringCastsToTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', (string) PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']));
    }

    public function testToStringReturnsTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', PartnerDescription::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])->toString());
    }
}
