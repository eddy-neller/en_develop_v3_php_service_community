<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\DomainException;

/**
 * Base des exceptions du module Forum : son fallback est 400.
 */
class ForumDomainException extends DomainException
{
}
