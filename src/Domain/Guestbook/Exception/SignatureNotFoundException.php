<?php

declare(strict_types=1);

namespace App\Domain\Guestbook\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

final class SignatureNotFoundException extends GuestbookDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Signature not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
