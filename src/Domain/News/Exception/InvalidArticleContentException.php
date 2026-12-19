<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidArticleContentException extends NewsDomainException implements InvalidArgumentInterface
{
    public static function tooShort(string $locale, int $min): self
    {
        return new self(sprintf('The "%s" content must be at least %d characters long.', $locale, $min));
    }

    public static function tooLong(string $locale, int $max): self
    {
        return new self(sprintf('The "%s" content must be at most %d characters long.', $locale, $max));
    }
}
