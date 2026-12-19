<?php

declare(strict_types=1);

namespace App\Domain\News\ValueObject;

use App\Domain\News\Exception\InvalidArticleTitleException;
use App\Domain\SharedKernel\ValueObject\LocalizedText;

/**
 * Titre de l'article, traduit. Unique par sa traduction anglaise, qui donne aussi le slug.
 *
 * Bornes reprises de l'API en_develop_v2, appliquées à chaque traduction.
 */
final readonly class ArticleTitle
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 100;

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
                throw InvalidArticleTitleException::tooShort($locale, self::MIN_LENGTH);
            }

            if ($length > self::MAX_LENGTH) {
                throw InvalidArticleTitleException::tooLong($locale, self::MAX_LENGTH);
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

    /**
     * La traduction anglaise : celle qui rend le titre unique et qui donne le slug.
     */
    public function toString(): string
    {
        return $this->value->toString();
    }

    public function __toString(): string
    {
        return $this->value->toString();
    }
}
