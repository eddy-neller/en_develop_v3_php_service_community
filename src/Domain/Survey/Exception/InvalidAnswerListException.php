<?php

declare(strict_types=1);

namespace App\Domain\Survey\Exception;

use App\Domain\SharedKernel\Exception\InvalidArgumentInterface;

/**
 * La liste des réponses d'une question, prise comme un tout : son nombre, ses doublons, et les
 * réponses existantes qu'elle désigne.
 */
final class InvalidAnswerListException extends SurveyDomainException implements InvalidArgumentInterface
{
    public static function tooFew(int $min): self
    {
        return new self(sprintf('A question must have at least %d answers.', $min));
    }

    public static function tooMany(int $max): self
    {
        return new self(sprintf('A question cannot have more than %d answers.', $max));
    }

    public static function duplicateTitle(): self
    {
        return new self('Two answers of a question cannot have the same title.');
    }

    public static function unknownAnswer(string $answerId): self
    {
        return new self(sprintf('The answer "%s" does not belong to this question.', $answerId));
    }

    public static function repeatedAnswer(string $answerId): self
    {
        return new self(sprintf('The answer "%s" is listed more than once.', $answerId));
    }
}
