<?php

declare(strict_types=1);

namespace App\Presentation\Member\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Member\Dto\Member\MemberProfileInput;
use App\Presentation\Member\State\Member\MemberGetProvider;
use App\Presentation\Member\State\Member\MemberProfileProcessor;
use App\Presentation\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * La fiche d'un membre : son pseudo (copie de celui d'identity) et son profil public.
 *
 * `/members/me` vise le porteur du jeton ; `/members/{userAccountId}` un membre quelconque, en
 * lecture pour tous, en écriture pour un administrateur. Un compte que le bus n'a pas encore
 * provisionné répond 404, même sur `/me`.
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
    ],
    routePrefix: '/community',
)]
final class MemberResource
{
    public const string PREFIX_NAME = 'community-members-';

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
    public DateTimeImmutable $createdAt;

    #[Groups(['community_member:read'])]
    public DateTimeImmutable $updatedAt;
}
