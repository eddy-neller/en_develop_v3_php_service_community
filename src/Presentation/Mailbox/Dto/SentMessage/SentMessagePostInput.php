<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\Dto\SentMessage;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * L'auteur est celui qui envoie. Le nombre de destinataires et la longueur du sujet et du corps sont
 * des règles du domaine (`Message`, `MessageSubject`, `MessageBody`) : elles ne se répètent pas ici.
 */
final class SentMessagePostInput
{
    /**
     * @var list<string>
     */
    #[Groups(['mailbox_sent_message:write'])]
    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)])]
    public array $recipientIds = [];

    #[Groups(['mailbox_sent_message:write'])]
    #[Assert\NotBlank]
    public string $subject;

    #[Groups(['mailbox_sent_message:write'])]
    #[Assert\NotBlank]
    public string $body;
}
