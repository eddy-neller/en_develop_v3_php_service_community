<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * L'intitulé donne aussi le slug : deux intitulés que seule la ponctuation distingue donneraient le
 * même, et sont donc refusés de la même façon.
 */
final class CategoryTitleAlreadyUsedException extends GalleryDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'A gallery category already has this title.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
