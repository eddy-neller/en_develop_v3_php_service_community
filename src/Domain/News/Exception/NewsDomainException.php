<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\DomainException;

/**
 * Base des exceptions du module News : son fallback est 400.
 */
class NewsDomainException extends DomainException
{
}
