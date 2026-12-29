<?php

declare(strict_types=1);

namespace App\Presentation\Survey\Dto\Question;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un champ absent reste inchangé. `answers` remplace la liste entière : une réponse avec `id` est
 * une réponse existante de la question, une réponse sans `id` est nouvelle.
 */
final class QuestionPatchInput
{
    #[Groups(['survey_question:write'])]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public ?string $title = null;

    /**
     * Dans l'ordre d'affichage : `[{"id": "…", "title": "…"}, {"title": "…"}, …]`.
     *
     * @var list<array{id?: string|null, title: string}>|null
     */
    #[Groups(['survey_question:write'])]
    #[Assert\Count(
        min: 2,
        max: 8,
        minMessage: 'A question must have at least {{ limit }} answers.',
        maxMessage: 'A question cannot have more than {{ limit }} answers.'
    )]
    #[Assert\All([
        // `Collection` laisse passer `null`, que le Processor lirait comme une réponse.
        new Assert\NotNull(),
        new Assert\Collection(
            fields: [
                'id' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(allowNull: true), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]),
                'title' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 100, normalizer: 'trim', minMessage: 'The answer must be at least {{ limit }} characters long.', maxMessage: 'The answer must be at most {{ limit }} characters long.')],
            ],
            allowExtraFields: false,
        ),
    ])]
    public ?array $answers = null;

    #[Groups(['survey_question:write'])]
    public ?bool $published = null;
}
