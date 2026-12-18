<?php

declare(strict_types=1);

namespace App\Domain\Survey\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

/**
 * Aucune réponse de ce nom, ou la réponse d'une question non publiée : pour un visiteur, c'est la
 * même chose, elle n'existe pas.
 */
final class AnswerNotFoundException extends SurveyDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Survey answer not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
