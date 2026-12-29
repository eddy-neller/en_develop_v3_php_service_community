<?php

declare(strict_types=1);

namespace App\Presentation\Survey\Dto\Question;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ.
 * Comme lui, elles ne comptent pas les espaces autour. Les intitulés en double se vérifient dans le
 * Domain, sans tenir compte de la casse.
 */
final class QuestionPostInput
{
    #[Groups(['survey_question:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public string $title;

    /**
     * Dans l'ordre d'affichage : `[{"title": "…"}, …]`.
     *
     * @var list<array{title: string}>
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
            fields: ['title' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 100, normalizer: 'trim', minMessage: 'The answer must be at least {{ limit }} characters long.', maxMessage: 'The answer must be at most {{ limit }} characters long.')]],
            allowExtraFields: false,
        ),
    ])]
    public array $answers = [];

    #[Groups(['survey_question:write'])]
    public bool $published = false;
}
