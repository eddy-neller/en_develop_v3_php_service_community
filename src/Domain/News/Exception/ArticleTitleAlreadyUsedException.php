<?php

declare(strict_types=1);

namespace App\Domain\News\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * Le titre anglais donne aussi le slug : deux titres que seule la ponctuation distingue donneraient
 * le même, et sont donc refusés de la même façon.
 */
final class ArticleTitleAlreadyUsedException extends NewsDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'An article already has this title.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
