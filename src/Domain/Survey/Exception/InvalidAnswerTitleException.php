<?php

declare(strict_types=1);

namespace App\Domain\Survey\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidAnswerTitleException extends SurveyDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The answer cannot be empty.');
    }

    public static function tooShort(int $min): self
    {
        return new self(sprintf('The answer must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The answer must be at most %d characters long.', $max));
    }
}
