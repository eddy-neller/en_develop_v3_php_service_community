<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\Dto\Site;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ.
 * Une traduction s'écrit `{"en": "…", "fr": "…"}` : l'anglais est obligatoire, le français non.
 */
final class SitePostInput
{
    #[Groups(['portfolio_site:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'The title must be at least {{ limit }} characters long.',
        maxMessage: 'The title must be at most {{ limit }} characters long.'
    )]
    public string $title;

    #[Groups(['portfolio_site:write'])]
    #[Assert\NotBlank]
    #[Assert\Url(normalizer: 'trim', requireTld: true)]
    #[Assert\Length(
        min: 10,
        max: 200,
        minMessage: 'The url must be at least {{ limit }} characters long.',
        maxMessage: 'The url must be at most {{ limit }} characters long.'
    )]
    public string $url;

    #[Groups(['portfolio_site:write'])]
    #[Assert\NotBlank]
    #[Assert\Date]
    public string $date;

    /** @var array<string, string> */
    #[Groups(['portfolio_site:write'])]
    #[Assert\NotBlank]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(min: 2, max: 200)],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(min: 2, max: 200)]),
        ],
        allowExtraFields: false,
    )]
    public array $role;

    #[Groups(['portfolio_site:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(
        min: 2,
        max: 200,
        minMessage: 'The technology must be at least {{ limit }} characters long.',
        maxMessage: 'The technology must be at most {{ limit }} characters long.'
    )]
    public string $technologie;

    /** @var array<string, string> */
    #[Groups(['portfolio_site:write'])]
    #[Assert\NotBlank]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(min: 2, max: 1000)],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(min: 2, max: 1000)]),
        ],
        allowExtraFields: false,
    )]
    public array $description;

    #[Groups(['portfolio_site:write'])]
    public bool $published = false;
}
