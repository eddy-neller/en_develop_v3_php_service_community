<?php

declare(strict_types=1);

namespace App\Presentation\Partner\Dto\Partner;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ.
 * Comme lui, elles ne comptent pas les espaces autour.
 * Une traduction s'écrit `{"en": "…", "fr": "…"}` : l'anglais est obligatoire, le français non.
 */
final class PartnerPostInput
{
    #[Groups(['partner:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public string $title;

    #[Groups(['partner:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Url(normalizer: 'trim', requireTld: true)]
    #[Assert\Length(
        min: 10,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The url must be at least {{ limit }} characters long.',
        maxMessage: 'The url must be at most {{ limit }} characters long.'
    )]
    public string $url;

    /** @var array<string, string> */
    #[Groups(['partner:write'])]
    #[Assert\NotBlank]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 1000, normalizer: 'trim')],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 1000, normalizer: 'trim')]),
        ],
        allowExtraFields: false,
    )]
    public array $description;

    /**
     * Compte du propriétaire, que **seul un administrateur** désigne, et doit désigner. Ignoré pour un
     * membre : il est le propriétaire de ce qu'il propose.
     */
    #[Groups(['partner:write'])]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $userAccountId = null;
}
