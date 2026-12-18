<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidCategoryDescriptionException extends GalleryDomainException implements InvalidArgumentInterface
{
    public static function tooShort(int $min): self
    {
        return new self(sprintf('The description must be at least %d characters long.', $min));
    }

    public static function tooLong(int $max): self
    {
        return new self(sprintf('The description must be at most %d characters long.', $max));
    }
}
