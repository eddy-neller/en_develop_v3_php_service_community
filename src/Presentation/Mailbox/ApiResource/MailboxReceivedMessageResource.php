<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Mailbox\Dto\ReceivedMessage\ReceivedMessagePatchInput;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageCollectionProvider;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageDeleteProcessor;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageGetProvider;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessagePatchProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Un message reçu, tel que le voit son destinataire : sa copie, et le contenu qu'elle lit. Contrat
 * repris de `/api/users/me/messages_received*` de l'API en_develop_v2, à ces écarts près :
 *
 * - l'URL, sous `/api/community/mailbox/received` ; `messages_received_count` devient
 *   `mailbox/received/count`, et `messages_received/moderate` `mailbox/received/moderate` ;
 * - le message est à plat dans la copie (`subject`, `body`, `sender`), plus une IRI `messageSent`,
 *   et le corps s'appelle `body`, plus `message` ; il est dans la liste aussi ;
 * - l'auteur est `sender`, un identifiant de compte et son pseudo, `null` tant qu'il n'est pas arrivé
 *   par le bus ; absent quand son compte a été supprimé. Ni avatar ni rôles, que ce service ne
 *   connaît pas ;
 * - une copie d'un autre membre répond 404, plus 403 : il n'a pas à savoir qu'elle existe.
 */
#[ApiResource(
    shortName: 'MailboxReceivedMessage',
    operations: [
        new GetCollection(
            uriTemplate: '/mailbox/received',
            openapi: new Model\Operation(
                summary: 'Lists the mailbox of the authenticated member, newest first',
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
            paginationClientItemsPerPage: true,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'col',
            provider: ReceivedMessageCollectionProvider::class,
        ),
        new Get(
            uriTemplate: '/mailbox/received/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Retrieves a received message: its recipient only',
                description: 'Reading it does not mark it read: that is a PATCH.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'get',
            provider: ReceivedMessageGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/mailbox/received/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Marks a received message unread, read, archived or deleted',
                description: '"deleted" is the trash: the message stays until it is deleted for good (DELETE).',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: ReceivedMessagePatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: ReceivedMessagePatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/mailbox/received/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Deletes a received message for good',
                description: 'Only from the mailbox of the authenticated member: the sender and the other recipients keep theirs.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: ReceivedMessageDeleteProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class MailboxReceivedMessageResource
{
    private const string PREFIX_NAME = 'community-mailbox-received-';

    #[Groups(['mailbox_received_message:read'])]
    public string $id;

    /**
     * `unread`, `read`, `archived` ou `deleted` (la corbeille).
     */
    #[Groups(['mailbox_received_message:read'])]
    public string $state;

    #[Groups(['mailbox_received_message:read'])]
    public string $subject;

    #[Groups(['mailbox_received_message:read'])]
    public string $body;

    /**
     * L'auteur : `{"userAccountId": "…", "username": "…"}`, le pseudo à `null` tant qu'il n'est pas
     * arrivé ici par le bus. Absent quand son compte a été supprimé.
     *
     * @var array{userAccountId: string, username: string|null}|null
     */
    #[Groups(['mailbox_received_message:read'])]
    public ?array $sender = null;

    /**
     * L'arrivée dans la boîte.
     */
    #[Groups(['mailbox_received_message:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['mailbox_received_message:read'])]
    public DateTimeImmutable $updatedAt;
}
