<?php

declare(strict_types=1);

namespace App\Domain\Member\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidMemberProfileException extends MemberDomainException implements InvalidArgumentInterface
{
    public static function lengthOutOfRange(string $field, int $min, int $max): self
    {
        return new self('The %field% must be between %min% and %max% characters long.', parameters: ['%field%' => $field, '%min%' => $min, '%max%' => $max]);
    }

    public static function invalidWebsite(): self
    {
        return new self('The website must be an http or https URL.');
    }
}
