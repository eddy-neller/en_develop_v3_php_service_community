<?php

declare(strict_types=1);

namespace App\Domain\Partner\Exception;

use App\Domain\SharedKernel\Exception\ForbiddenInterface;

/**
 * Le propriétaire illustre sa proposition tant qu'elle est en attente. Publiée, son image a été
 * validée : l'administrateur seul la remplace.
 */
final class PartnerImageEditDeniedException extends PartnerDomainException implements ForbiddenInterface
{
    public static function create(): self
    {
        return new self('Only the administrator can change the image of a published partner.');
    }
}
