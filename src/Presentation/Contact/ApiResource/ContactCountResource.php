<?php

declare(strict_types=1);

namespace App\Presentation\Contact\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Contact\State\Contact\ContactReceivedCountProvider;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Combien de demandes attendent la réponse du membre : `/users/me/contacts_received_count` de l'API
 * en_develop_v2. Une forme à part, donc une ressource à part (`src/Presentation/AGENTS.md`).
 */
#[ApiResource(
    shortName: 'ContactCount',
    operations: [
        new Get(
            uriTemplate: '/contacts/received/count',
            uriVariables: [],
            openapi: new Model\Operation(
                summary: 'Counts the requests awaiting the answer of the authenticated member',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: 'community-contacts-received-count',
            provider: ContactReceivedCountProvider::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ContactCountResource
{
    #[Groups(['contact_count:read'])]
    public int $count;
}
