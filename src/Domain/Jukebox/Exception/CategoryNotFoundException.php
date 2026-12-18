<?php

declare(strict_types=1);

namespace App\Domain\Jukebox\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

final class CategoryNotFoundException extends JukeboxDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Jukebox category not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
