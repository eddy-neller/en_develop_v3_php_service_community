<?php

declare(strict_types=1);

namespace App\Presentation\Partner\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Partner\Dto\Partner\PartnerImageInput;
use App\Presentation\Partner\Dto\Partner\PartnerPatchInput;
use App\Presentation\Partner\Dto\Partner\PartnerPostInput;
use App\Presentation\Partner\State\Partner\PartnerClickProcessor;
use App\Presentation\Partner\State\Partner\PartnerCollectionProvider;
use App\Presentation\Partner\State\Partner\PartnerDeleteProcessor;
use App\Presentation\Partner\State\Partner\PartnerGetProvider;
use App\Presentation\Partner\State\Partner\PartnerImageProcessor;
use App\Presentation\Partner\State\Partner\PartnerPatchProcessor;
use App\Presentation\Partner\State\Partner\PartnerPostProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Partenaire. Contrat repris de `/api/partners` de l'API en_develop_v2, à ces écarts près :
 *
 * - l'URL, sous `/api/community` ;
 * - la traduction : `description` se lit dans la langue de `Accept-Language` (repli anglais), comme
 *   avant, mais s'**écrit** en un objet par langue (`{"en": "…", "fr": "…"}`) ;
 * - le propriétaire est un identifiant de compte (`userAccountId`), plus l'IRI d'un utilisateur ;
 *   l'administrateur le change par le PATCH, comme il changeait `user` ;
 * - l'image se remplace par l'administrateur, à tout moment, ou par le propriétaire tant que le
 *   partenaire est en attente : l'ancienne API laissait tout membre remplacer celle de n'importe
 *   quel partenaire ;
 * - la liste se cherche (`q`) par titre, description ou url, et par le pseudo du propriétaire pour
 *   l'administrateur, sans casse ni accents obligatoires ;
 * - le compteur de clics répond 204 sans corps.
 *
 * Un partenaire en attente de publication n'existe que pour l'administrateur et pour le membre qui
 * l'a proposé : il est absent des listes des autres, qui reçoivent 404 par son identifiant. Le
 * propriétaire peut le voir et l'illustrer, rien d'autre.
 */
#[ApiResource(
    shortName: 'Partner',
    operations: [
        new Get(
            uriTemplate: '/partners/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: PartnerGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/partners/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'A partner without an image cannot be published (409). userAccountId hands the partner over to another account, including one left without an owner. The translated description is replaced as a whole: a language left out is deleted.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            input: PartnerPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: PartnerPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/partners/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_ADMIN')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: PartnerDeleteProcessor::class,
        ),
        new Patch(
            uriTemplate: '/partners/{id}/increment',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Counts a click on the link of a published Partner',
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
            processor: PartnerClickProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/partners',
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
                        description: 'Filters what the caller may see: visitors only see published partners, members also see the ones they proposed, administrators see all of them.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the title, the description and the URL, and for administrators the username of the owner, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: PartnerCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/partners',
            openapi: new Model\Operation(
                summary: 'Proposes a Partner, pending until an administrator publishes it',
                description: 'A member owns the partner it proposes. An administrator must name the owner (userAccountId).',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: PartnerPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: PartnerPostProcessor::class,
        ),
        new Post(
            uriTemplate: '/partners/{id}/image',
            inputFormats: ['multipart' => ['multipart/form-data']],
            requirements: ['id' => RouteRequirements::UUID],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Uploads the image of a Partner',
                description: 'PNG or JPEG, at most 2 MB and 1280x960 pixels. Replaces the previous image. The owner may only do so while the partner is pending; the administrator, at any time.',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'imageFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Image (PNG or JPEG, max 2 MB, max 1280x960px)',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: PartnerImageInput::class,
            read: false,
            name: self::PREFIX_NAME . 'image',
            processor: PartnerImageProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class PartnerResource
{
    private const string PREFIX_NAME = 'community-partners-';

    #[Groups(['partner:read'])]
    public string $id;

    #[Groups(['partner:read'])]
    public string $title;

    #[Groups(['partner:read'])]
    public string $slug;

    #[Groups(['partner:item:read'])]
    public string $url;

    /** Dans la langue de la requête, ou en anglais. */
    #[Groups(['partner:item:read'])]
    public string $description;

    #[Groups(['partner:read'])]
    public int $nbClic;

    #[Groups(['partner:read'])]
    public ?string $imageUrl = null;

    /** Pour l'administrateur et le propriétaire seulement (`PartnerResourcePresenter`). */
    #[Groups(['partner:read'])]
    public ?bool $published = null;

    /** Compte du propriétaire, pour l'administrateur seulement ; absent si le compte a été supprimé. */
    #[Groups(['partner:read'])]
    public ?string $userAccountId = null;

    /**
     * Toutes les traductions, pour le formulaire d'administration : `{"description": {"en": "…", "fr": "…"}}`.
     *
     * @var array<string, array<string, string>>|null
     */
    #[Groups(['partner:item:read'])]
    public ?array $translations = null;

    #[Groups(['partner:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['partner:item:read'])]
    public DateTimeImmutable $updatedAt;
}
