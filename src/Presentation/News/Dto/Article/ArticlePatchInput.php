<?php

declare(strict_types=1);

namespace App\Presentation\News\Dto\Article;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ. Comme
 * lui, elles ne comptent pas les espaces autour.
 * Un champ absent reste inchangé ; une traduction se remplace en bloc.
 */
final class ArticlePatchInput
{
    /** @var array<string, string>|null */
    #[Groups(['news_article:write'])]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 100, normalizer: 'trim')],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 100, normalizer: 'trim')]),
        ],
        allowExtraFields: false,
    )]
    public ?array $title = null;

    /** @var array<string, string>|null */
    #[Groups(['news_article:write'])]
    #[Assert\Collection(
        fields: [
            'en' => [new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 5000, normalizer: 'trim')],
            'fr' => new Assert\Optional([new Assert\Type('string'), new Assert\NotBlank(normalizer: 'trim'), new Assert\Length(min: 2, max: 5000, normalizer: 'trim')]),
        ],
        allowExtraFields: false,
    )]
    public ?array $content = null;

    /** L'administrateur seul publie : de la part d'un modérateur, 403. Un article sans image, 409. */
    #[Groups(['news_article:write'])]
    public ?bool $published = null;
}
