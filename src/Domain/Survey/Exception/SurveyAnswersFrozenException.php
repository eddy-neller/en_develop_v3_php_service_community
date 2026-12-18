<?php

declare(strict_types=1);

namespace App\Domain\Survey\Exception;

use App\Domain\SharedKernel\Exception\ConflictInterface;
use Throwable;

/**
 * Un vote porte sur une réponse précise : la retirer, la renommer ou en ajouter une changerait le
 * sens des votes déjà comptés. Dès le premier vote, la liste des réponses ne bouge plus ; l'intitulé
 * de la question et sa publication, eux, restent modifiables.
 */
final class SurveyAnswersFrozenException extends SurveyDomainException implements ConflictInterface
{
    public function __construct(
        string $message = 'The answers of a question cannot change once someone has voted.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
