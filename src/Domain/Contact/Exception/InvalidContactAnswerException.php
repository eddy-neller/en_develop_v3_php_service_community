<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

final class InvalidContactAnswerException extends ContactDomainException implements InvalidArgumentInterface
{
    public static function create(): self
    {
        return new self('A request is answered with "accepted" or "ignored".');
    }
}
