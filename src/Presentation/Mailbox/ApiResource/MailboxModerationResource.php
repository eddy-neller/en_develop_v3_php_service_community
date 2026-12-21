<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Mailbox\Dto\ReceivedMessage\ReceivedMessageModerationInput;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageModerationProcessor;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Plusieurs messages reçus passés d'un geste dans un état : `/users/me/messages_received/moderate`
 * de l'API en_develop_v2, où l'action était un nombre de 1 à 4 ; c'est ici l'état visé, `state`.
 * Sa réponse n'a pas la forme d'un message, d'où sa propre ressource (`src/Presentation/AGENTS.md`).
 */
#[ApiResource(
    shortName: 'MailboxModeration',
    operations: [
        new Post(
            uriTemplate: '/mailbox/received/moderate',
            status: 200,
            openapi: new Model\Operation(
                summary: 'Marks up to 30 received messages unread, read, archived or deleted at once',
                description: 'All or nothing: one message unknown, or from another mailbox, and none changes (404).',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: ReceivedMessageModerationInput::class,
            name: 'community-mailbox-received-moderate',
            processor: ReceivedMessageModerationProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class MailboxModerationResource
{
    #[Groups(['mailbox_moderation:read'])]
    public int $count;

    /**
     * Les messages traités, dans l'ordre de la demande.
     *
     * @var list<string>
     */
    #[Groups(['mailbox_moderation:read'])]
    public array $processedIds = [];
}
