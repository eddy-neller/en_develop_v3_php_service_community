<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\CreateQuestion;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class CreateQuestionCommand implements CommandInterface
{
    /**
     * @param list<string> $answers intitulés des réponses, dans l'ordre d'affichage
     */
    public function __construct(
        public string $title,
        public array $answers,
        public bool $published = false,
    ) {
    }
}
