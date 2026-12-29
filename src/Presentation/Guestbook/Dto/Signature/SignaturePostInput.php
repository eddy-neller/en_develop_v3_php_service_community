<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\Dto\Signature;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes du Domain, répétées ici pour rendre toutes les violations d'un coup, champ par champ.
 * Comme lui, elles ne comptent pas les espaces autour.
 */
final class SignaturePostInput
{
    #[Groups(['guestbook_signature:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 2,
        max: 40,
        normalizer: 'trim',
        minMessage: 'The author must be at least {{ limit }} characters long.',
        maxMessage: 'The author must be at most {{ limit }} characters long.'
    )]
    public string $auteur;

    #[Groups(['guestbook_signature:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 4,
        max: 500,
        normalizer: 'trim',
        minMessage: 'The message must be at least {{ limit }} characters long.',
        maxMessage: 'The message must be at most {{ limit }} characters long.'
    )]
    public string $message;
}
