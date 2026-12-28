<?php

declare(strict_types=1);

namespace App\Presentation\Forum\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Forum\Dto\Category\CategoryPatchInput;
use App\Presentation\Forum\Dto\Category\CategoryPostInput;
use App\Presentation\Forum\State\Category\CategoryCollectionProvider;
use App\Presentation\Forum\State\Category\CategoryDeleteProcessor;
use App\Presentation\Forum\State\Category\CategoryGetProvider;
use App\Presentation\Forum\State\Category\CategoryPatchProcessor;
use App\Presentation\Forum\State\Category\CategoryPostProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Catégorie du forum, à la façon de Discourse : une racine, ou une sous-catégorie d'une racine
 * (deux niveaux au plus), et des sujets dans l'une comme dans l'autre. Remplace le couple
 * `Category` → `Theme` de l'API en_develop_v2 : ses thèmes sont des sous-catégories.
 *
 * La liste rend les racines par rang, chacune avec ses sous-catégories (`children`) : toute la
 * page d'accueil du forum en une requête, sans pagination. Les compteurs `nbTopic`/`nbPost` sont
 * ceux de la catégorie seule ; `nbTopicTotal`/`nbPostTotal` et `lastPost` comptent aussi ses
 * sous-catégories.
 *
 * @phpstan-import-type ForumAuthorSummary from ForumTopicResource
 *
 * @phpstan-type CategoryLastPost array{
 *     id: string,
 *     topicId: string,
 *     topicTitle: string,
 *     createdAt: DateTimeImmutable,
 *     member: ForumAuthorSummary|null,
 * }
 * @phpstan-type ForumSubcategory array{
 *     id: string,
 *     name: string,
 *     slug: string,
 *     description: string|null,
 *     position: int,
 *     nbTopic: int,
 *     nbPost: int,
 *     lastPost: CategoryLastPost|null,
 * }
 */
#[ApiResource(
    shortName: 'ForumCategory',
    operations: [
        new Get(
            uriTemplate: '/forum/categories/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: CategoryGetProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/forum/categories',
            openapi: new Model\Operation(
                summary: 'Lists the root categories by rank, each with its subcategories',
                parameters: [
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the name and the description, whatever the case and with or without accents. A root is kept when one of its subcategories is found, with the found ones only.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ],
            ),
            paginationEnabled: false,
            name: self::PREFIX_NAME . 'col',
            provider: CategoryCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/forum/categories',
            openapi: new Model\Operation(
                description: 'Without `position`, the category takes the last place among its siblings.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: CategoryPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: CategoryPostProcessor::class,
        ),
        new Patch(
            uriTemplate: '/forum/categories/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'An absent field is left unchanged; `"description": null` removes the description, `"parentId": null` moves the category to the root. Under a new parent, it takes the last place unless `position` is given.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: CategoryPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: CategoryPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/forum/categories/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                description: 'Only an empty category can be deleted: move or delete its subcategories and topics first.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: CategoryDeleteProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ForumCategoryResource
{
    private const string PREFIX_NAME = 'community-forum-categories-';

    #[Groups(['forum_category:read'])]
    public string $id;

    #[Groups(['forum_category:read'])]
    public ?string $parentId = null;

    #[Groups(['forum_category:read'])]
    public string $name;

    #[Groups(['forum_category:read'])]
    public string $slug;

    #[Groups(['forum_category:read'])]
    public ?string $description = null;

    /** Rang parmi ses sœurs, à partir de 1. */
    #[Groups(['forum_category:read'])]
    public int $position;

    /** Sujets rangés directement dans la catégorie. */
    #[Groups(['forum_category:read'])]
    public int $nbTopic;

    /** Messages de ces sujets. */
    #[Groups(['forum_category:read'])]
    public int $nbPost;

    /** Sujets de la catégorie et de ses sous-catégories. */
    #[Groups(['forum_category:read'])]
    public int $nbTopicTotal;

    /** Messages de la catégorie et de ses sous-catégories. */
    #[Groups(['forum_category:read'])]
    public int $nbPostTotal;

    /**
     * Le message le plus récent de la catégorie et de ses sous-catégories :
     * `{"id": "…", "topicId": "…", "topicTitle": "…", "createdAt": "…", "member": {"userAccountId": "…", "username": "…"}}`,
     * `member` à `null` si son compte a été supprimé.
     *
     * @var CategoryLastPost|null
     */
    #[Groups(['forum_category:read'])]
    public ?array $lastPost = null;

    /**
     * Les sous-catégories, par rang, avec les mêmes champs sauf `children`.
     *
     * @var list<ForumSubcategory>
     */
    #[Groups(['forum_category:read'])]
    public array $children = [];

    #[Groups(['forum_category:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['forum_category:read'])]
    public DateTimeImmutable $updatedAt;
}
