<?php

declare(strict_types=1);

namespace App\Domain\Contact\Exception;

use App\Domain\SharedKernel\Exception\DomainException;

/**
 * Base des exceptions du module Contact : son fallback est 400.
 */
class ContactDomainException extends DomainException
{
}
