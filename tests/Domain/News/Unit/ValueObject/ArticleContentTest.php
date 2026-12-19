<?php

declare(strict_types=1);

namespace App\Tests\Domain\News\Unit\ValueObject;

use App\Domain\News\Exception\InvalidArticleContentException;
use App\Domain\News\ValueObject\ArticleContent;
use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;
use PHPUnit\Framework\TestCase;

final class ArticleContentTest extends TestCase
{
    public function testFromTranslationsKeepsEveryLocale(): void
    {
        $value = ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.']);

        $this->assertSame(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'], $value->toArray());
    }

    public function testTranslateFallsBackToTheDefaultLocale(): void
    {
        $value = ArticleContent::fromTranslations(['en' => 'The site is online.']);

        $this->assertSame('The site is online.', $value->translate('fr'));
    }

    public function testTranslateReturnsTheRequestedLocale(): void
    {
        $value = ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.']);

        $this->assertSame('Le site est en ligne.', $value->translate('fr'));
    }

    public function testFromTranslationsAcceptsTheBounds(): void
    {
        $value = ArticleContent::fromTranslations(['en' => str_repeat('é', 2), 'fr' => str_repeat('é', 5000)]);

        $this->assertSame(2, mb_strlen($value->translate('en')));
        $this->assertSame(5000, mb_strlen($value->translate('fr')));
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooShort(): void
    {
        $this->expectException(InvalidArticleContentException::class);
        $this->expectExceptionMessage('The "fr" content must be at least 2 characters long.');

        ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => str_repeat('a', 2 - 1)]);
    }

    public function testFromTranslationsThrowsWhenATranslationIsTooLong(): void
    {
        $this->expectException(InvalidArticleContentException::class);
        $this->expectExceptionMessage('The "en" content must be at most 5000 characters long.');

        ArticleContent::fromTranslations(['en' => str_repeat('a', 5000 + 1)]);
    }

    public function testFromTranslationsRequiresTheDefaultLocale(): void
    {
        $this->expectException(InvalidLocalizedTextException::class);
        $this->expectExceptionMessage('The "en" translation is required.');

        ArticleContent::fromTranslations(['fr' => 'Le site est en ligne.']);
    }

    public function testEqualsReturnsTrueForSameTranslations(): void
    {
        $this->assertTrue(
            ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'])
                ->equals(ArticleContent::fromTranslations(['fr' => 'Le site est en ligne.', 'en' => 'The site is online.'])),
        );
    }

    public function testEqualsReturnsFalseForDifferentTranslations(): void
    {
        $this->assertFalse(
            ArticleContent::fromTranslations(['en' => 'The site is online.'])
                ->equals(ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'])),
        );
    }

    public function testToStringCastsToTheDefaultTranslation(): void
    {
        $this->assertSame('The site is online.', (string) ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.']));
    }

    public function testToStringReturnsTheDefaultTranslation(): void
    {
        $this->assertSame('The site is online.', ArticleContent::fromTranslations(['en' => 'The site is online.', 'fr' => 'Le site est en ligne.'])->toString());
    }
}
