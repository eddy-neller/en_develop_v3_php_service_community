<?php

declare(strict_types=1);

namespace App\Tests\Domain\Portfolio\Unit\ValueObject;

use App\Domain\Portfolio\Exception\InvalidSiteRoleException;
use App\Domain\Portfolio\ValueObject\SiteRole;
use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;
use PHPUnit\Framework\TestCase;

final class SiteRoleTest extends TestCase
{
    public function testFromTranslationsKeepsEveryLocale(): void
    {
        $value = SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $value->toArray());
    }

    public function testTranslateFallsBackToTheDefaultLocale(): void
    {
        $value = SiteRole::fromTranslations(['en' => 'Developer']);

        $this->assertSame('Developer', $value->translate('fr'));
    }

    public function testTranslateReturnsTheRequestedLocale(): void
    {
        $value = SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame('Développeur', $value->translate('fr'));
    }

    public function testFromTranslationsAcceptsTheBounds(): void
    {
        $value = SiteRole::fromTranslations(['en' => str_repeat('é', 2), 'fr' => str_repeat('é', 200)]);

        $this->assertSame(2, mb_strlen($value->translate('en')));
        $this->assertSame(200, mb_strlen($value->translate('fr')));
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooShort(): void
    {
        $this->expectException(InvalidSiteRoleException::class);
        $this->expectExceptionMessage('The "fr" role must be at least 2 characters long.');

        SiteRole::fromTranslations(['en' => 'Developer', 'fr' => str_repeat('a', 2 - 1)]);
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooLong(): void
    {
        $this->expectException(InvalidSiteRoleException::class);
        $this->expectExceptionMessage('The "en" role must be at most 200 characters long.');

        SiteRole::fromTranslations(['en' => str_repeat('a', 200 + 1)]);
    }

    public function testFromTranslationsRequiresTheDefaultLocale(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "en" translation is required.');

        SiteRole::fromTranslations(['fr' => 'Développeur']);
    }

    public function testEqualsReturnsTrueForSameTranslations(): void
    {
        $this->assertTrue(
            SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])
                ->equals(SiteRole::fromTranslations(['fr' => 'Développeur', 'en' => 'Developer'])),
        );
    }

    public function testEqualsReturnsFalseForDifferentTranslations(): void
    {
        $this->assertFalse(
            SiteRole::fromTranslations(['en' => 'Developer'])
                ->equals(SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])),
        );
    }

    public function testToStringCastsToTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', (string) SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur']));
    }

    public function testToStringReturnsTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', SiteRole::fromTranslations(['en' => 'Developer', 'fr' => 'Développeur'])->toString());
    }
}
