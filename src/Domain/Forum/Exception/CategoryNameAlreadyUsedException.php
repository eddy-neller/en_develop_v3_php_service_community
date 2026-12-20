<?php

declare(strict_types=1);

namespace App\Domain\Forum\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * Le nom donne aussi le slug : deux noms que seule la ponctuation distingue donneraient le même, et
 * sont refusés de la même façon. L'unicité vaut parmi les sœurs : deux racines différentes peuvent
 * avoir chacune une sous-catégorie « Divers ».
 */
final class CategoryNameAlreadyUsedException extends ForumDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'A sibling forum category already has this name.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
