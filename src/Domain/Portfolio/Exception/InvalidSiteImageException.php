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
        return new self('Please upload a valid image (PNG or JPEG), "%mimeType%" given.', parameters: ['%mimeType%' => $mimeType]);
    }

    public static function tooLarge(int $maxSize): self
    {
        return new self('The image must be at most %maxSize% bytes.', parameters: ['%maxSize%' => $maxSize]);
    }

    public static function unreadable(): self
    {
        return new self('The image cannot be read.');
    }

    public static function tooWide(int $maxWidth, int $maxHeight): self
    {
        return new self('The image must be at most %maxWidth%x%maxHeight% pixels.', parameters: ['%maxWidth%' => $maxWidth, '%maxHeight%' => $maxHeight]);
    }
}
