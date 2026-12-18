<?php

declare(strict_types=1);

namespace App\Domain\Survey\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

final class QuestionNotFoundException extends SurveyDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Survey question not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
