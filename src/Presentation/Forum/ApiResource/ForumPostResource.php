<?php

declare(strict_types=1);

namespace App\Presentation\Forum\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Forum\Dto\Post\PostPatchInput;
use App\Presentation\Forum\Dto\Post\PostPostInput;
use App\Presentation\Forum\State\Post\PostCollectionProvider;
use App\Presentation\Forum\State\Post\PostDeleteProcessor;
use App\Presentation\Forum\State\Post\PostGetProvider;
use App\Presentation\Forum\State\Post\PostPatchProcessor;
use App\Presentation\Forum\State\Post\PostPostProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Message du forum. Contrat repris de `/api/forum/messages` de l'API en_develop_v2, à ces écarts
 * près :
 *
 * - l'URL, sous `/api/community/forum`, et en anglais (`posts`) ;
 * - le sujet est un identifiant (`topicId`), et le filtre `topic` de la liste est obligatoire ;
 * - l'auteur est un identifiant de compte et son profil public (`member`) : pseudo, citation,
 *   signature, userbar et nombre de messages. Ni avatar ni rôles, que ce service ne connaît pas ;
 * - le message initial ne se supprime pas (409) : c'est le sujet qu'on supprime.
 *
 * @phpstan-type ForumProfile array{
 *     userAccountId: string,
 *     username: string|null,
 *     quote: string|null,
 *     signature: string|null,
 *     userbarUrl: string|null,
 *     nbPost: int|null,
 * }
 */
#[ApiResource(
    shortName: 'ForumPost',
    operations: [
        new Get(
            uriTemplate: '/forum/posts/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: PostGetProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/forum/posts',
            openapi: new Model\Operation(
                summary: 'Lists the posts of a topic, the initial post first, then oldest first',
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: PostCollectionProvider::class,
            parameters: [
                'topic' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'uuid'],
                    description: 'The topic whose posts are listed.',
                    required: true,
                    constraints: [new Assert\NotBlank(), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)],
                ),
            ],
        ),
        new Post(
            uriTemplate: '/forum/posts',
            openapi: new Model\Operation(
                summary: 'Replies to an open ForumTopic',
                description: "A closed topic refuses every reply, a moderator's too (409).",
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: PostPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: PostPostProcessor::class,
        ),
        new Patch(
            uriTemplate: '/forum/posts/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'Its author or a moderator only, even in a closed topic.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: PostPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: PostPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/forum/posts/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                description: 'Its author or a moderator only. The initial post stays (409): delete the topic instead.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: PostDeleteProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ForumPostResource
{
    private const string PREFIX_NAME = 'community-forum-posts-';

    #[Groups(['forum_post:read'])]
    public string $id;

    #[Groups(['forum_post:read'])]
    public string $topicId;

    #[Groups(['forum_post:read'])]
    public string $content;

    /** Vrai pour le message qui ouvre le sujet. */
    #[Groups(['forum_post:read'])]
    public bool $initial;

    /**
     * L'auteur et son profil public :
     * `{"userAccountId": "…", "username": "…", "quote": "…", "signature": "…", "userbarUrl": "…", "nbPost": 12}`.
     * `null` si son compte a été supprimé ; tout sauf `userAccountId` est `null` tant que son profil
     * n'est pas arrivé ici par le bus.
     *
     * @var ForumProfile|null
     */
    #[Groups(['forum_post:read'])]
    public ?array $member = null;

    #[Groups(['forum_post:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['forum_post:read'])]
    public DateTimeImmutable $updatedAt;
}
