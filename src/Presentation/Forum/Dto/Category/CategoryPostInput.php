<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Category;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup. Comme lui, elles ne
 * comptent pas les espaces autour.
 */
final class CategoryPostInput
{
    #[Groups(['forum_category:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The name must be at least {{ limit }} characters long.',
        maxMessage: 'The name must be at most {{ limit }} characters long.'
    )]
    public string $name;

    #[Groups(['forum_category:write'])]
    #[Assert\Length(
        min: 2,
        max: 200,
        normalizer: 'trim',
        minMessage: 'The description must be at least {{ limit }} characters long.',
        maxMessage: 'The description must be at most {{ limit }} characters long.'
    )]
    public ?string $description = null;

    /** La racine qui l'accueille ; absent ou `null` : une racine. */
    #[Groups(['forum_category:write'])]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $parentId = null;

    /** Rang parmi ses sœurs, à partir de 1 ; absent : la dernière place. */
    #[Groups(['forum_category:write'])]
    #[Assert\Positive]
    public ?int $position = null;
}
