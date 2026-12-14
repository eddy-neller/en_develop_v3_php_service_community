<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidSiteImageException extends PortfolioDomainException implements InvalidArgumentInterface
{
    public static function missing(): self
    {
        return new self('Please upload an image.');
    }

    public static function invalidMimeType(string $mimeType): self
    {
        return new self(sprintf('Please upload a valid image (PNG or JPEG), "%s" given.', $mimeType));
    }

    public static function tooLarge(int $maxSize): self
    {
        return new self(sprintf('The image must be at most %d bytes.', $maxSize));
    }

    public static function unreadable(): self
    {
        return new self('The image cannot be read.');
    }

    public static function tooWide(int $maxWidth, int $maxHeight): self
    {
        return new self(sprintf('The image must be at most %dx%d pixels.', $maxWidth, $maxHeight));
    }
}
