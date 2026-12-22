<?php

declare(strict_types=1);

namespace App\Domain\Member\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidMemberUsernameException extends MemberDomainException implements InvalidArgumentInterface
{
    public static function empty(): self
    {
        return new self('The username cannot be empty.');
    }

    public static function tooLong(int $max): self
    {
        return new self('The username must be at most %max% characters long.', parameters: ['%max%' => $max]);
    }
}
