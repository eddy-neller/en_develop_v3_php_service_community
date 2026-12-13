<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\Dto\Signature;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class SignaturePostInput
{
    #[Groups(['guestbook_signature:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(
        min: 2,
        max: 40,
        minMessage: 'The author must be at least {{ limit }} characters long.',
        maxMessage: 'The author must be at most {{ limit }} characters long.'
    )]
    public string $auteur;

    #[Groups(['guestbook_signature:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(
        min: 4,
        max: 500,
        minMessage: 'The message must be at least {{ limit }} characters long.',
        maxMessage: 'The message must be at most {{ limit }} characters long.'
    )]
    public string $message;
}
