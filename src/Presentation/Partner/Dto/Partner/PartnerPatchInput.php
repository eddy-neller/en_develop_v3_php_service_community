<?php

declare(strict_types=1);

namespace App\Presentation\Partner\Dto\Partner;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ.
 * Une traduction s'écrit `{"en": "…", "fr": "…"}` : l'anglais est obligatoire, le français non.
 */
final class PartnerPatchInput
{
    #[Groups(['partner:write'])]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public ?string $title = null;

    #[Groups(['partner:write'])]
    #[Assert\Url(normalizer: 'trim', requireTld: true)]
    #[Assert\Length(
        min: 10,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The url must be at least {{ limit }} characters long.',
        maxMessage: 'The url must be at most {{ limit }} characters long.'
    )]
    public ?string $url = null;

    /** @var array<string, string>|null */
    #[Groups(['partner:write'])]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 1000, normalizer: 'trim')],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 1000, normalizer: 'trim')]),
        ],
        allowExtraFields: false,
    )]
    public ?array $description = null;

    /** Un partenaire sans image ne se publie pas : 409. */
    #[Groups(['partner:write'])]
    public ?bool $published = null;

    /**
     * Nouveau propriétaire : le compte auquel l'administrateur confie le partenaire, y compris un
     * partenaire resté sans propriétaire. Absent, le propriétaire ne change pas.
     */
    #[Groups(['partner:write'])]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public ?string $userAccountId = null;
}
