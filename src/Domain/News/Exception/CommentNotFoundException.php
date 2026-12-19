<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

final class CommentNotFoundException extends NewsDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Comment not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
