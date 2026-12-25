<?php

declare(strict_types=1);

namespace App\Presentation\Member\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Member\Dto\Member\MemberProfileInput;
use App\Presentation\Member\Dto\Member\MemberUserbarInput;
use App\Presentation\Member\State\Member\MemberCollectionProvider;
use App\Presentation\Member\State\Member\MemberGetProvider;
use App\Presentation\Member\State\Member\MemberProfileProcessor;
use App\Presentation\Member\State\Member\MemberUserbarProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * La fiche d'un membre : son pseudo (copie de celui d'identity) et son profil public.
 *
 * `/members/me` vise le porteur du jeton ; `/members/{userAccountId}` un membre quelconque, en
 * lecture pour tous, en écriture pour un administrateur. Un compte que le bus n'a pas encore
 * provisionné répond 404, même sur `/me`.
 *
 * `/members` liste les membres actifs pour l'administrateur seul, avec une recherche `q` sur le
 * pseudo, la ville et le métier : l'administration y trouve un membre sans interroger identity.
 */
#[ApiResource(
    shortName: 'CommunityMember',
    operations: [
        new Get(
            uriTemplate: '/members/me',
            uriVariables: [],
            openapi: new Model\Operation(
                summary: 'Retrieves the member of the authenticated account',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'me-get',
            provider: MemberGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/members/me',
            uriVariables: [],
            openapi: new Model\Operation(
                summary: 'Updates the public profile of the authenticated account',
                description: 'An omitted field is left as is; an empty string clears it.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: MemberProfileInput::class,
            read: false,
            name: self::PREFIX_NAME . 'me-patch',
            processor: MemberProfileProcessor::class,
        ),
        new Post(
            uriTemplate: '/members/me/userbar',
            inputFormats: ['multipart' => ['multipart/form-data']],
            uriVariables: [],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Uploads the userbar of the authenticated account',
                description: 'PNG, GIF or JPEG, at most 200 KB, exactly 350x19 pixels. Replaces the previous userbar.',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'userbarFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Userbar (PNG, GIF or JPEG, max 200 KB, 350x19px)',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: MemberUserbarInput::class,
            read: false,
            name: self::PREFIX_NAME . 'me-userbar',
            processor: MemberUserbarProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/members',
            openapi: new Model\Operation(
                summary: 'Lists the active members',
                description: 'Administrators only. `q` searches the username, the city and the job, whatever the case and with or without accents.',
                parameters: [
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'username' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                ],
                security: [['JWT' => []]]
            ),
            paginationClientItemsPerPage: true,
            security: "is_granted('ROLE_ADMIN')",
            name: self::PREFIX_NAME . 'col',
            provider: MemberCollectionProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/members/others',
            openapi: new Model\Operation(
                summary: 'Lists the other active members',
                description: 'The member directory: every active member but the authenticated one, by username unless `order` says otherwise. `q` searches the username, the city and the job, whatever the case and with or without accents.',
                parameters: [
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'username' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                ],
                security: [['JWT' => []]]
            ),
            paginationClientItemsPerPage: true,
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::OTHERS_OPERATION_NAME,
            provider: MemberCollectionProvider::class,
        ),
        new Get(
            uriTemplate: '/members/{userAccountId}',
            requirements: ['userAccountId' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: MemberGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/members/{userAccountId}',
            requirements: ['userAccountId' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Updates the public profile of a member',
                description: 'An omitted field is left as is; an empty string clears it.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: MemberProfileInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: MemberProfileProcessor::class,
        ),
        new Post(
            uriTemplate: '/members/{userAccountId}/userbar',
            inputFormats: ['multipart' => ['multipart/form-data']],
            requirements: ['userAccountId' => RouteRequirements::UUID],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Uploads the userbar of a member',
                description: 'PNG, GIF or JPEG, at most 200 KB, exactly 350x19 pixels. Replaces the previous userbar.',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'userbarFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Userbar (PNG, GIF or JPEG, max 200 KB, 350x19px)',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: MemberUserbarInput::class,
            read: false,
            name: self::PREFIX_NAME . 'userbar',
            processor: MemberUserbarProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class MemberResource
{
    public const string PREFIX_NAME = 'community-members-';

    /**
     * L'annuaire, `/members/others` : la liste de l'administrateur, moins celui qui la consulte.
     * C'est à ce nom que `MemberCollectionProvider` les distingue.
     */
    public const string OTHERS_OPERATION_NAME = self::PREFIX_NAME . 'others';

    #[ApiProperty(identifier: true)]
    #[Groups(['community_member:read'])]
    public string $userAccountId;

    #[Groups(['community_member:read'])]
    public ?string $username = null;

    #[Groups(['community_member:read'])]
    public ?string $city = null;

    #[Groups(['community_member:read'])]
    public ?string $hobbies = null;

    #[Groups(['community_member:read'])]
    public ?string $job = null;

    #[Groups(['community_member:read'])]
    public ?string $quote = null;

    #[Groups(['community_member:read'])]
    public ?string $signature = null;

    #[Groups(['community_member:read'])]
    public ?string $website = null;

    #[Groups(['community_member:read'])]
    public ?string $userbarUrl = null;

    /**
     * Messages écrits dans le forum, sujets ouverts compris : l'ancien `nbForumMessage`. Le même
     * nombre que le `nbPost` de l'auteur sous chacun de ses messages.
     */
    #[Groups(['community_member:read'])]
    public int $nbForumPost = 0;

    #[Groups(['community_member:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['community_member:read'])]
    public DateTimeImmutable $updatedAt;
}
