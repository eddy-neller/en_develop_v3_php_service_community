<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Post;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup. Comme lui, elles ne
 * comptent pas les espaces autour. L'auteur est celui qui écrit : rien à désigner.
 */
final class PostPostInput
{
    #[Groups(['forum_post:write'])]
    #[Assert\NotBlank]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public string $topicId;

    #[Groups(['forum_post:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 5,
        max: 1000,
        normalizer: 'trim',
        minMessage: 'The content must be at least {{ limit }} characters long.',
        maxMessage: 'The content must be at most {{ limit }} characters long.'
    )]
    public string $content;
}
