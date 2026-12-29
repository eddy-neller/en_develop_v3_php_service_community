<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Jukebox\Dto\Category\CategoryPatchInput;
use App\Presentation\Jukebox\Dto\Category\CategoryPostInput;
use App\Presentation\Jukebox\State\Category\CategoryCollectionProvider;
use App\Presentation\Jukebox\State\Category\CategoryDeleteProcessor;
use App\Presentation\Jukebox\State\Category\CategoryGetProvider;
use App\Presentation\Jukebox\State\Category\CategoryPatchProcessor;
use App\Presentation\Jukebox\State\Category\CategoryPostProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catégorie du jukebox. Contrat repris de `/api/jukebox/categories` de l'API en_develop_v2, à ces
 * écarts près :
 *
 * - l'URL, sous `/api/community` ;
 * - le parent est un identifiant (`parentId`), plus une IRI ; `null` dans un PATCH la remonte à la
 *   racine ;
 * - `level` est calculé à la lecture (plus de nested set) ; `nbSongTotal` (morceaux de toute
 *   la branche), `hasChildren` et `nbChildren` (de quoi déplier un menu et compter ses
 *   sous-catégories sans lire la catégorie), `ancestors` (le fil d'Ariane, de la racine au parent)
 *   et `children` sont nouveaux ;
 * - une catégorie qui contient encore des sous-catégories ou des morceaux ne se supprime pas (409),
 *   l'ancienne API supprimait toute la branche ; déplacer une catégorie sous l'une de ses
 *   descendantes est refusé (422) ;
 * - la liste est paginée pour tous.
 */
#[ApiResource(
    shortName: 'JukeboxCategory',
    operations: [
        new Get(
            uriTemplate: '/jukebox/categories/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: CategoryGetProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/jukebox/categories',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'level' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbSong' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbSongTotal' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'level',
                        in: 'query',
                        description: 'Depth in the tree: 0 for the root categories.',
                        required: false,
                        schema: ['type' => 'integer', 'minimum' => 0],
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the title and the description, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: CategoryCollectionProvider::class,
            parameters: [
                'parent' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'uuid'],
                    description: 'Only the direct subcategories of this category.',
                    required: false,
                    constraints: new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS),
                ),
            ],
        ),
        new Post(
            uriTemplate: '/jukebox/categories',
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: CategoryPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: CategoryPostProcessor::class,
        ),
        new Patch(
            uriTemplate: '/jukebox/categories/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'An absent field is left unchanged; `"description": null` removes the description, `"parentId": null` moves the category to the root.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: CategoryPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: CategoryPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/jukebox/categories/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                description: 'Only an empty category can be deleted: move or delete its subcategories and songs first.',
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
final class JukeboxCategoryResource
{
    private const string PREFIX_NAME = 'community-jukebox-categories-';

    #[Groups(['jukebox_category:read'])]
    public string $id;

    #[Groups(['jukebox_category:read'])]
    public string $title;

    #[Groups(['jukebox_category:read'])]
    public string $slug;

    #[Groups(['jukebox_category:item:read'])]
    public ?string $description = null;

    #[Groups(['jukebox_category:read'])]
    public ?string $parentId = null;

    /** 0 pour une catégorie racine. */
    #[Groups(['jukebox_category:read'])]
    public int $level;

    /** Morceaux rangés directement dans la catégorie. */
    #[Groups(['jukebox_category:read'])]
    public int $nbSong;

    /** Morceaux de toute la branche, la catégorie comprise. */
    #[Groups(['jukebox_category:read'])]
    public int $nbSongTotal;

    /** A au moins une sous-catégorie : un menu sait la déplier, la liste ne portant pas `children`. */
    #[Groups(['jukebox_category:read'])]
    public bool $hasChildren = false;

    /** Sous-catégories directes : un menu les compte sans déplier la catégorie. */
    #[Groups(['jukebox_category:read'])]
    public int $nbChildren = 0;

    /**
     * Le fil d'Ariane, de la racine au parent.
     *
     * @var list<array{id: string, title: string, slug: string}>
     */
    #[Groups(['jukebox_category:item:read'])]
    public array $ancestors = [];

    /**
     * Les sous-catégories directes, par intitulé.
     *
     * @var list<array{id: string, title: string, slug: string}>
     */
    #[Groups(['jukebox_category:item:read'])]
    public array $children = [];

    #[Groups(['jukebox_category:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['jukebox_category:item:read'])]
    public DateTimeImmutable $updatedAt;
}
