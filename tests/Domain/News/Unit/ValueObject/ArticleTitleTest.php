<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\ValueObject;

use App\Domain\News\Exception\InvalidArticleTitleException;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;
use PHPUnit\Framework\TestCase;

final class ArticleTitleTest extends TestCase
{
    public function testFromTranslationsKeepsEveryLocale(): void
    {
        $value = ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site']);

        $this->assertSame(['en' => 'Site launch', 'fr' => 'Lancement du site'], $value->toArray());
    }

    public function testTranslateFallsBackToTheDefaultLocale(): void
    {
        $value = ArticleTitle::fromTranslations(['en' => 'Site launch']);

        $this->assertSame('Site launch', $value->translate('fr'));
    }

    public function testTranslateReturnsTheRequestedLocale(): void
    {
        $value = ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site']);

        $this->assertSame('Lancement du site', $value->translate('fr'));
    }

    public function testFromTranslationsAcceptsTheBounds(): void
    {
        $value = ArticleTitle::fromTranslations(['en' => str_repeat('é', 2), 'fr' => str_repeat('é', 100)]);

        $this->assertSame(2, mb_strlen($value->translate('en')));
        $this->assertSame(100, mb_strlen($value->translate('fr')));
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooShort(): void
    {
        $this->expectException(InvalidArticleTitleException::class);
        $this->expectExceptionMessage('The "fr" title must be at least 2 characters long.');

        ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => str_repeat('a', 2 - 1)]);
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooLong(): void
    {
        $this->expectException(InvalidArticleTitleException::class);
        $this->expectExceptionMessage('The "en" title must be at most 100 characters long.');

        ArticleTitle::fromTranslations(['en' => str_repeat('a', 100 + 1)]);
    }

    public function testFromTranslationsRequiresTheDefaultLocale(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "en" translation is required.');

        ArticleTitle::fromTranslations(['fr' => 'Lancement du site']);
    }

    public function testEqualsReturnsTrueForSameTranslations(): void
    {
        $this->assertTrue(
            ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site'])
                ->equals(ArticleTitle::fromTranslations(['fr' => 'Lancement du site', 'en' => 'Site launch'])),
        );
    }

    public function testEqualsReturnsFalseForDifferentTranslations(): void
    {
        $this->assertFalse(
            ArticleTitle::fromTranslations(['en' => 'Site launch'])
                ->equals(ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site'])),
        );
    }

    public function testToStringCastsToTheDefaultTranslation(): void
    {
        $this->assertSame('Site launch', (string) ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site']));
    }

    public function testToStringReturnsTheDefaultTranslation(): void
    {
        $this->assertSame('Site launch', ArticleTitle::fromTranslations(['en' => 'Site launch', 'fr' => 'Lancement du site'])->toString());
    }
}
