<?php

declare(strict_types=1);

namespace App\Presentation\Contact\Dto\Contact;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * L'auteur de la demande est celui qui l'envoie : rien à désigner que son destinataire.
 */
final class ContactPostInput
{
    #[Groups(['contact:write'])]
    #[Assert\NotBlank]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    public string $recipientId;
}
