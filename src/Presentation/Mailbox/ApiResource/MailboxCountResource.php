<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageCountProvider;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Combien de messages contient la boîte du membre, dans certains états ou dans tous :
 * `/users/me/messages_received_count` de l'API en_develop_v2. Une forme à part, donc une ressource à
 * part (`src/Presentation/AGENTS.md`).
 */
#[ApiResource(
    shortName: 'MailboxCount',
    operations: [
        new Get(
            uriTemplate: '/mailbox/received/count',
            uriVariables: [],
            openapi: new Model\Operation(
                summary: 'Counts the messages in the mailbox of the authenticated member',
                description: 'All of them, or those in some states: ?state=unread for the badge of new messages.',
                parameters: [
                    new Model\Parameter(
                        name: 'state',
                        in: 'query',
                        description: 'Only the messages in this state: unread, read, archived or deleted.',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['unread', 'read', 'archived', 'deleted']],
                    ),
                    new Model\Parameter(
                        name: 'state[]',
                        in: 'query',
                        description: 'Only the messages in one of these states.',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['unread', 'read', 'archived', 'deleted']]],
                        explode: true,
                    ),
                ],
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: 'community-mailbox-received-count',
            provider: ReceivedMessageCountProvider::class,
        ),
    ],
    routePrefix: '/community',
)]
final class MailboxCountResource
{
    #[Groups(['mailbox_count:read'])]
    public int $count;
}
