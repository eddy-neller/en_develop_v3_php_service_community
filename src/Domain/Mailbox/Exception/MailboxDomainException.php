<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\Exception;

use App\Domain\SharedKernel\Exception\DomainException;

/**
 * Base des exceptions du module Mailbox : son fallback est 400.
 */
class MailboxDomainException extends DomainException
{
}
