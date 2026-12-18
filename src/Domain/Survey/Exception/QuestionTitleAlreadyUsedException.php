<?php

declare(strict_types=1);

namespace App\Domain\Survey\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * L'intitulé donne aussi le slug : deux intitulés que seule la ponctuation distingue (« PHP ? » et
 * « PHP ! ») donneraient le même, et sont donc refusés de la même façon.
 */
final class QuestionTitleAlreadyUsedException extends SurveyDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'A survey question already has this title.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
