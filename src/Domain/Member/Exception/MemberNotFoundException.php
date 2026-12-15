<?php

declare(strict_types=1);

namespace App\Domain\Member\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

/**
 * Le compte n'a pas (encore) de membre ici, ou il a ete supprime : une pierre tombale n'existe plus
 * pour l'API. « Pas encore » couvre l'inscription dont le fait n'a pas fini de traverser le bus.
 */
final class MemberNotFoundException extends MemberDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Member not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
