<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\Dto\ReceivedMessage;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un état pour plusieurs messages reçus. Leur nombre (un à trente, chacun une fois) est une règle du
 * domaine (`ReceivedMessageBatch`) : elle ne se répète pas ici.
 */
final class ReceivedMessageModerationInput
{
    #[Groups(['mailbox_moderation:write'])]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ReceivedMessagePatchInput::STATES, message: 'The state must be one of: unread, read, archived, deleted.')]
    public string $state;

    /**
     * @var list<string>
     */
    #[Groups(['mailbox_moderation:write'])]
    #[Assert\All([new Assert\NotBlank(), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)])]
    public array $messages = [];
}
