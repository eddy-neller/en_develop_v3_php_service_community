<?php

declare(strict_types=1);

namespace App\Domain\Partner\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * Un partenaire publié a toujours une image : il ne se publie qu'une fois illustré, et comme
 * l'image se remplace sans jamais se retirer, il le reste.
 */
final class PartnerImageRequiredException extends PartnerDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'A partner cannot be published without an image.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
