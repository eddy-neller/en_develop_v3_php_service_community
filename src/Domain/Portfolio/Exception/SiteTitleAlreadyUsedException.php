<?php

declare(strict_types=1);

namespace App\Domain\Portfolio\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * Le titre donne aussi le slug : deux titres que seule la ponctuation distingue (« Nasdy » et
 * « Nasdy ! ») donneraient le même, et sont donc refusés de la même façon.
 */
final class SiteTitleAlreadyUsedException extends PortfolioDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'A site already has this title.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
