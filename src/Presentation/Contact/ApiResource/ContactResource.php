<?php

declare(strict_types=1);

namespace App\Presentation\Contact\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Contact\Dto\Contact\ContactPatchInput;
use App\Presentation\Contact\Dto\Contact\ContactPostInput;
use App\Presentation\Contact\State\Contact\ContactCollectionProvider;
use App\Presentation\Contact\State\Contact\ContactDeleteProcessor;
use App\Presentation\Contact\State\Contact\ContactGetProvider;
use App\Presentation\Contact\State\Contact\ContactPatchProcessor;
use App\Presentation\Contact\State\Contact\ContactPostProcessor;
use App\Presentation\Contact\State\Contact\ContactReceivedCollectionProvider;
use App\Presentation\Contact\State\Contact\ContactSentCollectionProvider;
use App\Presentation\Contact\State\Contact\ContactWithMemberProvider;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Demande de contact entre deux membres, puis contact une fois acceptée. Contrat repris de
 * `/api/users/me/contacts*` de l'API en_develop_v2, à ces écarts près :
 *
 * - l'URL, sous `/api/community/contacts` ; `contacts_received`, `contacts_sent` et
 *   `contacts_received_count` deviennent `contacts/received`, `contacts/sent` et
 *   `contacts/received/count` ;
 * - une seule demande entre deux membres, quel qu'en soit le sens : plus de seconde ligne inversée à
 *   l'acceptation. `GET /contacts` liste les contacts acceptés des deux côtés ;
 * - les membres sont `requester` (l'auteur) et `recipient` (le destinataire) au lieu de `user` et
 *   `contact`, chacun un identifiant de compte et son pseudo, `null` tant qu'il n'est pas arrivé par
 *   le bus. Ni avatar ni rôles, que ce service ne connaît pas ;
 * - le destinataire est un identifiant de compte (`recipientId`), plus une IRI ;
 * - la demande se lit par ses deux membres, plus seulement par son auteur ; un autre reçoit 404 ;
 * - le destinataire rompt aussi un contact accepté ; une demande en attente ou ignorée reste à son
 *   seul auteur ;
 * - une demande ignorée peut encore être acceptée par son destinataire ; son auteur, à qui l'ancienne
 *   API le disait, la voit toujours en attente (`asked`), à sa date d'envoi ;
 * - `GET /contacts/with/{userAccountId}` est nouvelle : la demande qui lie le membre à un autre.
 */
#[ApiResource(
    shortName: 'Contact',
    operations: [
        new GetCollection(
            uriTemplate: '/contacts',
            openapi: new Model\Operation(
                summary: 'Lists the contacts of the authenticated member, newest first',
                description: 'The accepted requests, whether the member sent or received them.',
                security: [['JWT' => []]]
            ),
            paginationClientItemsPerPage: true,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'col',
            provider: ContactCollectionProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/contacts/received',
            openapi: new Model\Operation(
                summary: 'Lists the requests the authenticated member received, newest first',
                parameters: [
                    new Model\Parameter(
                        name: 'state',
                        in: 'query',
                        description: 'Only the requests in this state: asked, accepted or ignored.',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['asked', 'accepted', 'ignored']],
                    ),
                    new Model\Parameter(
                        name: 'state[]',
                        in: 'query',
                        description: 'Only the requests in one of these states.',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['asked', 'accepted', 'ignored']]],
                        explode: true,
                    ),
                ],
                security: [['JWT' => []]]
            ),
            paginationClientItemsPerPage: true,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'received-col',
            provider: ContactReceivedCollectionProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/contacts/sent',
            openapi: new Model\Operation(
                summary: 'Lists the requests the authenticated member sent, newest first',
                parameters: [
                    new Model\Parameter(
                        name: 'state',
                        in: 'query',
                        description: 'Only the requests in this state: asked or accepted. Ignored means asked: the author is not told.',
                        required: false,
                        schema: ['type' => 'string', 'enum' => ['asked', 'accepted', 'ignored']],
                    ),
                    new Model\Parameter(
                        name: 'state[]',
                        in: 'query',
                        description: 'Only the requests in one of these states. Ignored means asked: the author is not told.',
                        required: false,
                        schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['asked', 'accepted', 'ignored']]],
                        explode: true,
                    ),
                ],
                security: [['JWT' => []]]
            ),
            paginationClientItemsPerPage: true,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'sent-col',
            provider: ContactSentCollectionProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/contacts/with/{userAccountId}',
            uriVariables: ['userAccountId' => new Link(fromClass: self::class, identifiers: ['userAccountId'])],
            requirements: ['userAccountId' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Finds the request that links the authenticated member to another one',
                description: 'Whichever way it goes and whatever its state. At most one element; empty when nothing links them.',
                security: [['JWT' => []]]
            ),
            paginationEnabled: false,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'with-member',
            provider: ContactWithMemberProvider::class,
        ),
        new Get(
            uriTemplate: '/contacts/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Retrieves a Contact: its two members only',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'get',
            provider: ContactGetProvider::class,
        ),
        new Post(
            uriTemplate: '/contacts',
            openapi: new Model\Operation(
                summary: 'Asks a member to become a contact',
                description: 'At most 200 accepted contacts per member, and 50 sent requests that are not accepted, ignored ones included. One request between two members, whichever way it goes.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: ContactPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: ContactPostProcessor::class,
        ),
        new Patch(
            uriTemplate: '/contacts/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Answers a request: accepted or ignored',
                description: 'Its recipient only. An ignored request can still be accepted; an accepted one no longer changes. Accepting is refused when either member already has 200 accepted contacts.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: ContactPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: ContactPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/contacts/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Withdraws a request or breaks a contact',
                description: 'Its author withdraws a request in any state; either member breaks an accepted contact.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: ContactDeleteProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ContactResource
{
    private const string PREFIX_NAME = 'community-contacts-';

    #[Groups(['contact:read'])]
    public string $id;

    /**
     * `asked`, `accepted` ou `ignored`, ce dernier pour le seul destinataire.
     */
    #[Groups(['contact:read'])]
    public string $state;

    /**
     * L'auteur de la demande : `{"userAccountId": "…", "username": "…"}`, le pseudo à `null` tant
     * qu'il n'est pas arrivé ici par le bus.
     *
     * @var array{userAccountId: string, username: string|null}
     */
    #[Groups(['contact:read'])]
    public array $requester;

    /**
     * Son destinataire, de la même forme.
     *
     * @var array{userAccountId: string, username: string|null}
     */
    #[Groups(['contact:read'])]
    public array $recipient;

    #[Groups(['contact:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['contact:read'])]
    public DateTimeImmutable $updatedAt;
}
