<?php

declare(strict_types=1);

namespace App\Domain\Partner\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

final class PartnerNotFoundException extends PartnerDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Partner not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
