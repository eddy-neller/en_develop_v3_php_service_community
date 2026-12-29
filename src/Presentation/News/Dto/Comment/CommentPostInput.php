<?php

declare(strict_types=1);

namespace App\Presentation\News\Dto\Comment;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup. L'auteur est celui qui
 * écrit : rien à désigner.
 */
final class CommentPostInput
{
    #[Groups(['news_comment:write'])]
    #[Assert\NotBlank]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public string $articleId;

    #[Groups(['news_comment:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 5,
        max: 1000,
        normalizer: 'trim',
        minMessage: 'The comment must be at least {{ limit }} characters long.',
        maxMessage: 'The comment must be at most {{ limit }} characters long.'
    )]
    public string $content;
}
