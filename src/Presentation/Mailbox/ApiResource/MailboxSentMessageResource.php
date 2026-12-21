<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Mailbox\Dto\SentMessage\SentMessagePostInput;
use App\Presentation\Mailbox\State\SentMessage\SentMessageCollectionProvider;
use App\Presentation\Mailbox\State\SentMessage\SentMessageGetProvider;
use App\Presentation\Mailbox\State\SentMessage\SentMessagePostProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Un message tel que son auteur le retrouve dans ses envois. Contrat repris de
 * `/api/users/me/messages_sent*` de l'API en_develop_v2, à ces écarts près :
 *
 * - l'URL, sous `/api/community/mailbox/sent` ;
 * - les destinataires sont des identifiants de compte (`recipientIds`), plus des IRI d'utilisateurs ;
 *   la réponse les rend dans `recipients`, chacun avec son pseudo ;
 * - le corps s'appelle `body`, plus `message`, et il est dans la liste aussi ;
 * - un message d'un autre auteur répond 404, plus 403.
 *
 * Pas de suppression, comme dans l'API en_develop_v2 : chaque destinataire garde sa copie.
 */
#[ApiResource(
    shortName: 'MailboxSentMessage',
    operations: [
        new GetCollection(
            uriTemplate: '/mailbox/sent',
            openapi: new Model\Operation(
                summary: 'Lists the messages the authenticated member sent, newest first',
                security: [['JWT' => []]]
            ),
            paginationClientItemsPerPage: true,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'col',
            provider: SentMessageCollectionProvider::class,
        ),
        new Get(
            uriTemplate: '/mailbox/sent/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Retrieves a sent message: its sender only',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'get',
            provider: SentMessageGetProvider::class,
        ),
        new Post(
            uriTemplate: '/mailbox/sent',
            openapi: new Model\Operation(
                summary: 'Sends a message to one to eight members',
                description: 'All or none: one recipient unknown, or whose mailbox is full (80 unread or 2000 messages), and the message goes to nobody.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: SentMessagePostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: SentMessagePostProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class MailboxSentMessageResource
{
    private const string PREFIX_NAME = 'community-mailbox-sent-';

    #[Groups(['mailbox_sent_message:read'])]
    public string $id;

    #[Groups(['mailbox_sent_message:read'])]
    public string $subject;

    #[Groups(['mailbox_sent_message:read'])]
    public string $body;

    /**
     * Les destinataires, dans l'ordre de l'envoi : `{"userAccountId": "…", "username": "…"}`, le
     * pseudo à `null` pour un membre que ce service ne connaît pas, ou plus.
     *
     * @var list<array{userAccountId: string, username: string|null}>
     */
    #[Groups(['mailbox_sent_message:read'])]
    public array $recipients = [];

    #[Groups(['mailbox_sent_message:read'])]
    public DateTimeImmutable $createdAt;
}
