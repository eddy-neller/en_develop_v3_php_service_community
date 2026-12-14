<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\ValueObject;

use App\Domain\SharedKernel\Exception\InvalidLocalizedTextException;

/**
 * Texte traduit : une valeur par langue, la langue par défaut obligatoire.
 *
 * Remplace Gedmo Translatable de l'API en_develop_v2, qui écrivait dans la langue de la requête et
 * rangeait les traductions dans une table à part. Ici, toutes les langues s'écrivent ensemble et
 * vivent dans l'agrégat : la lecture choisit la langue, l'écriture n'en dépend pas.
 *
 * Les langues sont celles du site (`framework.enabled_locales`) : en ajouter une, c'est changer les
 * deux.
 */
final readonly class LocalizedText
{
    public const string DEFAULT_LOCALE = 'en';

    public const array SUPPORTED_LOCALES = ['en', 'fr'];

    /**
     * @param array<string, string> $translations
     */
    private function __construct(
        private array $translations,
    ) {
    }

    /**
     * @param array<string, string> $translations
     */
    public static function fromArray(array $translations): self
    {
        foreach (array_keys($translations) as $locale) {
            if (!in_array($locale, self::SUPPORTED_LOCALES, true)) {
                throw InvalidLocalizedTextException::unsupportedLocale($locale);
            }
        }

        $normalized = [];

        // Parcourue dans l'ordre des langues, pas dans celui du client : deux textes égaux ont le
        // même tableau, et `equals()` peut comparer par `===`.
        foreach (self::SUPPORTED_LOCALES as $locale) {
            if (!array_key_exists($locale, $translations)) {
                continue;
            }

            $text = trim($translations[$locale]);

            if ('' === $text) {
                throw InvalidLocalizedTextException::emptyTranslation($locale);
            }

            $normalized[$locale] = $text;
        }

        if (!isset($normalized[self::DEFAULT_LOCALE])) {
            throw InvalidLocalizedTextException::missingDefaultTranslation(self::DEFAULT_LOCALE);
        }

        return new self($normalized);
    }

    /**
     * Le texte dans la langue demandée, ou dans la langue par défaut s'il n'y est pas traduit.
     */
    public function translate(string $locale): string
    {
        return $this->translations[$locale] ?? $this->translations[self::DEFAULT_LOCALE];
    }

    /**
     * @return array<string, string> dans l'ordre de `SUPPORTED_LOCALES`
     */
    public function toArray(): array
    {
        return $this->translations;
    }

    public function equals(self $other): bool
    {
        return $this->translations === $other->translations;
    }

    public function toString(): string
    {
        return $this->translations[self::DEFAULT_LOCALE];
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
