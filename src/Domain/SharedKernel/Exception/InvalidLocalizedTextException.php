<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Exception;

final class InvalidLocalizedTextException extends DomainException implements InvalidArgumentInterface
{
    public static function unsupportedLocale(string $locale): self
    {
        return new self(sprintf('The locale "%s" is not supported.', $locale));
    }

    public static function emptyTranslation(string $locale): self
    {
        return new self(sprintf('The "%s" translation cannot be empty.', $locale));
    }

    public static function missingDefaultTranslation(string $locale): self
    {
        return new self(sprintf('The "%s" translation is required.', $locale));
    }
}
