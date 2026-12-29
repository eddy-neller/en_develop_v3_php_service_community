<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Portfolio\Dto\Site\SiteImageInput;
use App\Presentation\Portfolio\Dto\Site\SitePatchInput;
use App\Presentation\Portfolio\Dto\Site\SitePostInput;
use App\Presentation\Portfolio\State\Site\SiteClickProcessor;
use App\Presentation\Portfolio\State\Site\SiteCollectionProvider;
use App\Presentation\Portfolio\State\Site\SiteDeleteProcessor;
use App\Presentation\Portfolio\State\Site\SiteGetProvider;
use App\Presentation\Portfolio\State\Site\SiteImageProcessor;
use App\Presentation\Portfolio\State\Site\SitePatchProcessor;
use App\Presentation\Portfolio\State\Site\SitePostProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Site du portfolio. Contrat repris de `/api/sites` de l'API en_develop_v2, à cinq écarts près :
 *
 * - l'URL, sous `/api/community` ;
 * - les traductions : `role` et `description` se lisent dans la langue de `Accept-Language`
 *   (repli anglais), comme avant, mais s'**écrivent** en un objet par langue
 *   (`{"en": "…", "fr": "…"}`) au lieu d'une écriture par langue de requête ;
 * - `date` est aussi dans la liste, que l'administrateur trie dessus ;
 * - le compteur de clics répond 204 sans corps ;
 * - `q` cherche dans le titre, la description, le rôle (en toute langue), la technologie et l'url,
 *   sans casse ni accents obligatoires.
 *
 * Un visiteur ne voit que les sites publiés, y compris par leur identifiant ; un administrateur les
 * voit tous, avec `published` et les traductions complètes (`translations`).
 */
#[ApiResource(
    shortName: 'PortfolioSite',
    operations: [
        new Get(
            uriTemplate: '/sites/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: SiteGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/sites/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'Updates the fields sent. Each translated field (role, description) is replaced as a whole: a language left out is deleted.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: SitePatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: SitePatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/sites/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: SiteDeleteProcessor::class,
        ),
        new Patch(
            uriTemplate: '/sites/{id}/increment',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Counts a click on the link of a published Portfolio Site',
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
            processor: SiteClickProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/sites',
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
                                'date' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbClic' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'published' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'published',
                        in: 'query',
                        description: 'Administrators only: filter on publication. Ignored for visitors, who only see published sites.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the title, the description, the role, the technology and the URL, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: SiteCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/sites',
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: SitePostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: SitePostProcessor::class,
        ),
        new Post(
            uriTemplate: '/sites/{id}/image',
            inputFormats: ['multipart' => ['multipart/form-data']],
            requirements: ['id' => RouteRequirements::UUID],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Uploads the screenshot of a Portfolio Site',
                description: 'PNG or JPEG, at most 2 MB and 1280x960 pixels. Replaces the previous screenshot.',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'imageFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Screenshot (PNG or JPEG, max 2 MB, max 1280x960px)',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: SiteImageInput::class,
            read: false,
            name: self::PREFIX_NAME . 'image',
            processor: SiteImageProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class SiteResource
{
    private const string PREFIX_NAME = 'community-sites-';

    #[Groups(['portfolio_site:read'])]
    public string $id;

    #[Groups(['portfolio_site:read'])]
    public string $title;

    #[Groups(['portfolio_site:read'])]
    public string $slug;

    #[Groups(['portfolio_site:item:read'])]
    public string $url;

    /** Jour au format `Y-m-d`. */
    #[Groups(['portfolio_site:read'])]
    public string $date;

    /** Dans la langue de la requête, ou en anglais. */
    #[Groups(['portfolio_site:item:read'])]
    public string $role;

    #[Groups(['portfolio_site:item:read'])]
    public string $technologie;

    /** Dans la langue de la requête, ou en anglais. */
    #[Groups(['portfolio_site:item:read'])]
    public string $description;

    #[Groups(['portfolio_site:read'])]
    public int $nbClic;

    #[Groups(['portfolio_site:read'])]
    public ?string $imageUrl = null;

    #[ApiProperty(security: "is_granted('ROLE_ADMIN')")]
    #[Groups(['portfolio_site:read'])]
    public bool $published;

    /**
     * Toutes les traductions, pour le formulaire d'administration : `{"role": {"en": "…", "fr": "…"}, "description": {…}}`.
     *
     * @var array<string, array<string, string>>
     */
    #[ApiProperty(security: "is_granted('ROLE_ADMIN')")]
    #[Groups(['portfolio_site:item:read'])]
    public array $translations = [];

    #[Groups(['portfolio_site:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['portfolio_site:item:read'])]
    public DateTimeImmutable $updatedAt;
}
