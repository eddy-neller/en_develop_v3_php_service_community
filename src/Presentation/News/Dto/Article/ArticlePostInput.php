<?php

declare(strict_types=1);

namespace App\Presentation\News\Dto\Article;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ. Comme
 * lui, elles ne comptent pas les espaces autour.
 * Une traduction s'écrit `{"en": "…", "fr": "…"}` : l'anglais est obligatoire, le français non.
 * L'auteur est celui qui écrit : rien à désigner.
 */
final class ArticlePostInput
{
    /** @var array<string, string> */
    #[Groups(['news_article:write'])]
    #[Assert\NotBlank]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 100, normalizer: 'trim')],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 100, normalizer: 'trim')]),
        ],
        allowExtraFields: false,
    )]
    public array $title;

    /** @var array<string, string> */
    #[Groups(['news_article:write'])]
    #[Assert\NotBlank]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 5000, normalizer: 'trim')],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 5000, normalizer: 'trim')]),
        ],
        allowExtraFields: false,
    )]
    public array $content;
}
