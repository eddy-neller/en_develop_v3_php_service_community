<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\Dto\ReceivedMessage;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

final class ReceivedMessagePatchInput
{
    public const array STATES = ['unread', 'read', 'archived', 'deleted'];

    #[Groups(['mailbox_received_message:write'])]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: self::STATES, message: 'The state must be one of: unread, read, archived, deleted.')]
    public string $state;
}
