<?php

declare(strict_types=1);

namespace App\Tests\Domain\SharedKernel\Unit\ValueObject;

use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;
use App\Domain\SharedKernel\ValueObject\LocalizedText;
use PHPUnit\Framework\TestCase;

final class LocalizedTextTest extends TestCase
{
    public function testFromArrayKeepsEveryTranslation(): void
    {
        $text = LocalizedText::fromArray(['en' => 'Developer', 'fr' => 'Développeur']);

        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $text->toArray());
    }

    public function testFromArrayTrimsEveryTranslation(): void
    {
        $text = LocalizedText::fromArray(['en' => '  Developer ', 'fr' => ' Développeur  ']);

        $this->assertSame(['en' => 'Developer', 'fr' => 'Développeur'], $text->toArray());
    }

    public function testFromArrayOrdersTranslationsBySupportedLocale(): void
    {
        $text = LocalizedText::fromArray(['fr' => 'Développeur', 'en' => 'Developer']);

        $this->assertSame(['en', 'fr'], array_keys($text->toArray()));
    }

    public function testFromArrayAcceptsTheDefaultLocaleAlone(): void
    {
        $this->assertSame(['en' => 'Developer'], LocalizedText::fromArray(['en' => 'Developer'])->toArray());
    }

    public function testFromArrayThrowsWhenTheDefaultTranslationIsMissing(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "en" translation is required.');

        LocalizedText::fromArray(['fr' => 'Développeur']);
    }

    public function testFromArrayThrowsWhenATranslationIsEmpty(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "fr" translation cannot be empty.');

        LocalizedText::fromArray(['en' => 'Developer', 'fr' => '   ']);
    }

    public function testFromArrayThrowsOnAnUnsupportedLocale(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The locale "de" is not supported.');

        LocalizedText::fromArray(['en' => 'Developer', 'de' => 'Entwickler']);
    }

    public function testTranslateReturnsTheRequestedLocale(): void
    {
        $this->assertSame('Développeur', LocalizedText::fromArray(['en' => 'Developer', 'fr' => 'Développeur'])->translate('fr'));
    }

    public function testTranslateFallsBackToTheDefaultLocale(): void
    {
        $this->assertSame('Developer', LocalizedText::fromArray(['en' => 'Developer'])->translate('fr'));
        $this->assertSame('Developer', LocalizedText::fromArray(['en' => 'Developer'])->translate('de'));
    }

    public function testEqualsReturnsTrueForSameTranslationsInAnyOrder(): void
    {
        $this->assertTrue(
            LocalizedText::fromArray(['en' => 'Developer', 'fr' => 'Développeur'])
                ->equals(LocalizedText::fromArray(['fr' => 'Développeur', 'en' => 'Developer'])),
        );
    }

    public function testEqualsReturnsFalseForDifferentTranslations(): void
    {
        $this->assertFalse(
            LocalizedText::fromArray(['en' => 'Developer', 'fr' => 'Développeur'])
                ->equals(LocalizedText::fromArray(['en' => 'Developer', 'fr' => 'Intégrateur'])),
        );
    }

    public function testToStringCastsToTheDefaultTranslation(): void
    {
        $this->assertSame('Developer', (string) LocalizedText::fromArray(['en' => 'Developer', 'fr' => 'Développeur']));
    }
}
