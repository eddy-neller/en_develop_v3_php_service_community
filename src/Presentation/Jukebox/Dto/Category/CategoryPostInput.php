<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\Dto\Category;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ.
 * Comme lui, elles ne comptent pas les espaces autour.
 */
final class CategoryPostInput
{
    #[Groups(['jukebox_category:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public string $title;

    #[Groups(['jukebox_category:write'])]
    #[Assert\Length(
        min: 2,
        max: 1000,
        normalizer: 'trim',
        minMessage: 'The description must be at least {{ limit }} characters long.',
        maxMessage: 'The description must be at most {{ limit }} characters long.'
    )]
    public ?string $description = null;

    /** La catégorie parente ; absente ou `null`, une catégorie racine. */
    #[Groups(['jukebox_category:write'])]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $parentId = null;
}
