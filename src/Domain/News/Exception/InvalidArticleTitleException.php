<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidArticleTitleException extends NewsDomainException implements InvalidArgumentInterface
{
    public static function tooShort(string $locale, int $min): self
    {
        return new self('The "%locale%" title must be at least %min% characters long.', parameters: ['%locale%' => $locale, '%min%' => $min]);
    }

    public static function tooLong(string $locale, int $max): self
    {
        return new self('The "%locale%" title must be at most %max% characters long.', parameters: ['%locale%' => $locale, '%max%' => $max]);
    }
}
