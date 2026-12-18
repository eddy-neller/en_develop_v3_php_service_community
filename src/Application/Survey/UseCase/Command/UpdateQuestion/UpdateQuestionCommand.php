<?php

declare(strict_types=1);

namespace App\Application\Survey\UseCase\Command\UpdateQuestion;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un champ `null` est un champ absent du PATCH : il reste inchangé. `answers` remplace la liste
 * entière : une réponse avec `id` est une réponse existante de la question, une réponse sans `id`
 * est nouvelle, une réponse existante absente est retirée.
 */
final readonly class UpdateQuestionCommand implements CommandInterface
{
    /**
     * @param list<array{id: string|null, title: string}>|null $answers dans l'ordre d'affichage
     */
    public function __construct(
        public string $questionId,
        public ?string $title = null,
        public ?array $answers = null,
        public ?bool $published = null,
    ) {
    }
}
