<?php

declare(strict_types=1);

namespace App\Presentation\Contact\Dto\Contact;

use App\Domain\Contact\ValueObject\ContactStatus;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * La réponse du destinataire. Le Domain refuse aussi `asked`, répété ici pour une violation lisible.
 */
final class ContactPatchInput
{
    #[Groups(['contact:write'])]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [ContactStatus::Accepted->value, ContactStatus::Ignored->value], message: 'A request is answered with "accepted" or "ignored".')]
    public string $state;
}
