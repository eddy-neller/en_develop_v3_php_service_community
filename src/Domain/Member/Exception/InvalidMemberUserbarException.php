<?php

declare(strict_types=1);

namespace App\Domain\Member\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidMemberUserbarException extends MemberDomainException implements InvalidArgumentInterface
{
    public static function missing(): self
    {
        return new self('Please upload a userbar.');
    }

    public static function invalidMimeType(string $mimeType): self
    {
        return new self('Please upload a valid userbar (PNG, GIF or JPEG), "%mimeType%" given.', parameters: ['%mimeType%' => $mimeType]);
    }

    public static function tooLarge(int $maxSize): self
    {
        return new self('The userbar must be at most %maxSize% bytes.', parameters: ['%maxSize%' => $maxSize]);
    }

    public static function unreadable(): self
    {
        return new self('The userbar cannot be read.');
    }

    public static function wrongDimensions(int $width, int $height): self
    {
        return new self('The userbar must be exactly %width%x%height% pixels.', parameters: ['%width%' => $width, '%height%' => $height]);
    }
}
