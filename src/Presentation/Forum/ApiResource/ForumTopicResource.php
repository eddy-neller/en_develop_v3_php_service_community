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
use App\Presentation\Forum\Dto\Topic\TopicMoveInput;
use App\Presentation\Forum\Dto\Topic\TopicPatchInput;
use App\Presentation\Forum\Dto\Topic\TopicPostInput;
use App\Presentation\Forum\State\Topic\TopicCollectionProvider;
use App\Presentation\Forum\State\Topic\TopicDeleteProcessor;
use App\Presentation\Forum\State\Topic\TopicGetProvider;
use App\Presentation\Forum\State\Topic\TopicMoveProcessor;
use App\Presentation\Forum\State\Topic\TopicPatchProcessor;
use App\Presentation\Forum\State\Topic\TopicPostProcessor;
use App\Presentation\Forum\State\Topic\TopicViewProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Sujet du forum. Contrat repris de `/api/forum/sujets` de l'API en_develop_v2, à ces écarts près :
 *
 * - l'URL, sous `/api/community/forum`, et en anglais (`topics`) ;
 * - la catégorie est un identifiant (`categoryId`), racine ou sous-catégorie : le thème n'existe plus ;
 * - le sujet naît avec son message initial (`content`), que `PATCH` corrige avec le titre ;
 * - l'auteur est un identifiant de compte et son pseudo (`member`), `null` une fois le compte
 *   supprimé : le sujet reste ;
 * - la modération (ouvrir, fermer, épingler, désépingler) se fait en lot, par action nommée :
 *   `ForumTopicModerationResource` ;
 * - la liste se cherche (`q`) par titre et par pseudo de l'auteur, sans casse ni accents obligatoires.
 *
 * Un sujet fermé n'accepte plus aucune réponse, modérateur compris, jusqu'à sa réouverture.
 *
 * @phpstan-import-type ForumProfile from ForumPostResource
 *
 * @phpstan-type ForumAuthorSummary array{userAccountId: string, username: string|null}
 */
#[ApiResource(
    shortName: 'ForumTopic',
    operations: [
        new Get(
            uriTemplate: '/forum/topics/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Retrieves a ForumTopic with its initial post',
            ),
            name: self::PREFIX_NAME . 'get',
            provider: TopicGetProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/forum/topics',
            openapi: new Model\Operation(
                summary: 'Lists topics: pinned first, then by most recent post',
                parameters: [
                    new Model\Parameter(
                        name: 'includeSubcategories',
                        in: 'query',
                        description: 'With `category`: the topics of its subcategories too.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(name: 'pinned', in: 'query', required: false, schema: ['type' => 'boolean']),
                    new Model\Parameter(name: 'closed', in: 'query', required: false, schema: ['type' => 'boolean']),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the title and the username of the author, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: TopicCollectionProvider::class,
            parameters: [
                'category' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'uuid'],
                    description: 'Only the topics of this category. Without it, the latest topics of the whole forum.',
                    required: false,
                    constraints: new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS),
                ),
            ],
        ),
        new Post(
            uriTemplate: '/forum/topics',
            openapi: new Model\Operation(
                summary: 'Opens a ForumTopic with its initial post',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: TopicPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: TopicPostProcessor::class,
        ),
        new Patch(
            uriTemplate: '/forum/topics/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'Its author or a moderator only, even when closed. An absent field is left unchanged; `content` is the initial post.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: TopicPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: TopicPatchProcessor::class,
        ),
        new Patch(
            uriTemplate: '/forum/topics/{id}/move',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Moves a ForumTopic, with all its posts, to another category',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: TopicMoveInput::class,
            read: false,
            name: self::PREFIX_NAME . 'move',
            processor: TopicMoveProcessor::class,
        ),
        new Patch(
            uriTemplate: '/forum/topics/{id}/increment',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Counts a view of a topic',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject(['application/merge-patch+json' => []]),
                    required: false,
                ),
            ),
            input: false,
            output: false,
            read: false,
            deserialize: false,
            name: self::PREFIX_NAME . 'increment',
            processor: TopicViewProcessor::class,
        ),
        new Delete(
            uriTemplate: '/forum/topics/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                description: 'With all its posts. A moderator only.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: TopicDeleteProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ForumTopicResource
{
    private const string PREFIX_NAME = 'community-forum-topics-';

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public string $id;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public string $categoryId;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public string $title;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public string $slug;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public bool $pinned;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public bool $closed;

    /** Messages du sujet, message initial compris. */
    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public int $nbPost;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public int $nbView;

    /**
     * L'auteur : `{"userAccountId": "…", "username": "…"}`, `null` si son compte a été supprimé.
     *
     * @var ForumAuthorSummary|null
     */
    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public ?array $member = null;

    /**
     * Le message le plus récent : `{"id": "…", "createdAt": "…", "member": {…}|null}`.
     *
     * @var array{id: string, createdAt: DateTimeImmutable, member: ForumAuthorSummary|null}|null
     */
    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public ?array $lastPost = null;

    /**
     * Le message initial, avec le seul sujet (absent des listes) : le même contenu que
     * `GET /forum/posts/{id}`.
     *
     * @var array{id: string, content: string, member: ForumProfile|null, createdAt: DateTimeImmutable, updatedAt: DateTimeImmutable}|null
     */
    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public ?array $initialPost = null;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['forum_topic:read', 'forum_topic_moderation:read'])]
    public DateTimeImmutable $updatedAt;
}
