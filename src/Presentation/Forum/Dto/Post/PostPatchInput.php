<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Post;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Le contenu est le seul champ d'un message qui se corrige : il est donc obligatoire.
 */
final class PostPatchInput
{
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
