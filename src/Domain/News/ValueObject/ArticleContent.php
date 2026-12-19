<?php

declare(strict_types=1);

namespace App\Domain\News\ValueObject;

use App\Domain\News\Exception\InvalidArticleContentException;
use App\Domain\SharedKernel\ValueObject\LocalizedText;

/**
 * Corps de l'article, traduit. Bornes appliquées à chaque traduction : 2 caractères comme dans
 * l'API en_develop_v2, 5000 au plus au lieu de ses 1000, trop courts pour une actualité.
 */
final readonly class ArticleContent
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 5000;

    private function __construct(
        private LocalizedText $value,
    ) {
    }

    /**
     * @param array<string, string> $translations
     */
    public static function fromTranslations(array $translations): self
    {
        $text = LocalizedText::fromArray($translations);

        foreach ($text->toArray() as $locale => $translation) {
            $length = mb_strlen($translation);

            if ($length < self::MIN_LENGTH) {
                throw InvalidArticleContentException::tooShort($locale, self::MIN_LENGTH);
            }

            if ($length > self::MAX_LENGTH) {
                throw InvalidArticleContentException::tooLong($locale, self::MAX_LENGTH);
            }
        }

        return new self($text);
    }

    public function translate(string $locale): string
    {
        return $this->value->translate($locale);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->value->toArray();
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }

    public function toString(): string
    {
        return $this->value->toString();
    }

    public function __toString(): string
    {
        return $this->value->toString();
    }
}
