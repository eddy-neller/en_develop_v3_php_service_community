<?php

declare(strict_types=1);

namespace App\Presentation\News\Dto\Comment;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Le contenu est le seul champ d'un commentaire qui se corrige : il est donc obligatoire.
 */
final class CommentPatchInput
{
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
