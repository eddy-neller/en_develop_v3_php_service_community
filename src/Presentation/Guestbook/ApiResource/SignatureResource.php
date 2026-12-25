<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Guestbook\Dto\Signature\SignaturePatchInput;
use App\Presentation\Guestbook\Dto\Signature\SignaturePostInput;
use App\Presentation\Guestbook\State\Signature\SignatureCollectionProvider;
use App\Presentation\Guestbook\State\Signature\SignatureDeleteProcessor;
use App\Presentation\Guestbook\State\Signature\SignatureGetProvider;
use App\Presentation\Guestbook\State\Signature\SignaturePatchProcessor;
use App\Presentation\Guestbook\State\Signature\SignaturePostProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Livre d'or. Contrat repris de `/api/signatures` de l'API en_develop_v2, à l'URL près : mêmes
 * champs (`auteur` compris), même pagination (`X-Total-Count`, `X-Total-Pages`), même tri.
 * Signer ne demande aucun compte ; corriger et retirer sont réservés aux modérateurs.
 */
#[ApiResource(
    shortName: 'GuestbookSignature',
    operations: [
        new Get(
            uriTemplate: '/signatures/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: SignatureGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/signatures/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: SignaturePatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: SignaturePatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/signatures/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: SignatureDeleteProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/signatures',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the author and the message, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: SignatureCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/signatures',
            input: SignaturePostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: SignaturePostProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class SignatureResource
{
    private const string PREFIX_NAME = 'community-signatures-';

    #[Groups(['guestbook_signature:read'])]
    public string $id;

    #[Groups(['guestbook_signature:read'])]
    public string $auteur;

    #[Groups(['guestbook_signature:read'])]
    public string $message;

    #[Groups(['guestbook_signature:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['guestbook_signature:item:read'])]
    public DateTimeImmutable $updatedAt;
}
