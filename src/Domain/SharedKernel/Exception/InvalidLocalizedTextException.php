<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Exception;

final class InvalidLocalizedTextException extends DomainException implements InvalidArgumentInterface
{
    public static function unsupportedLocale(string $locale): self
    {
        return new self('The locale "%locale%" is not supported.', parameters: ['%locale%' => $locale]);
    }

    public static function emptyTranslation(string $locale): self
    {
        return new self('The "%locale%" translation cannot be empty.', parameters: ['%locale%' => $locale]);
    }

    public static function missingDefaultTranslation(string $locale): self
    {
        return new self('The "%locale%" translation is required.', parameters: ['%locale%' => $locale]);
    }
}
