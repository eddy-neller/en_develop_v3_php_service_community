<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Gallery\Dto\Image\ImageFileInput;
use App\Presentation\Gallery\Dto\Image\ImagePatchInput;
use App\Presentation\Gallery\Dto\Image\ImageUploadInput;
use App\Presentation\Gallery\State\Image\ImageCollectionProvider;
use App\Presentation\Gallery\State\Image\ImageDeleteProcessor;
use App\Presentation\Gallery\State\Image\ImageFileProcessor;
use App\Presentation\Gallery\State\Image\ImageGetProvider;
use App\Presentation\Gallery\State\Image\ImagePatchProcessor;
use App\Presentation\Gallery\State\Image\ImageUploadProcessor;
use App\Presentation\Gallery\State\Image\ImageViewProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Image de la galerie. Contrat repris de `/api/gallery/images` de l'API en_develop_v2, à ces écarts
 * près :
 *
 * - l'URL, sous `/api/community` ;
 * - l'image se dépose avec son fichier, en une requête multipart (`imageFile` et `categoryId`) :
 *   l'ancienne API créait une image vide, puis attendait son fichier sur une seconde route, qui ne
 *   sert plus qu'à le remplacer ;
 * - la catégorie est un identifiant (`categoryId`), plus une IRI ; la liste se filtre sur une
 *   catégorie (`category`), et sur toute sa branche avec `includeSubcategories=true` ;
 * - l'auteur est un identifiant de compte (`userAccountId`), montré à l'administrateur seul et
 *   effacé quand le compte est supprimé : l'image reste, et n'est plus qu'à l'administrateur ;
 * - le compteur de vues répond 204 sans corps ; la liste est paginée pour tous.
 *
 * Déposer est réservé aux modérateurs ; retoucher, déplacer et supprimer, à l'administrateur et au
 * modérateur qui a déposé l'image (403 pour les autres).
 */
#[ApiResource(
    shortName: 'GalleryImage',
    operations: [
        new Get(
            uriTemplate: '/gallery/images/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: ImageGetProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/gallery/images',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'imageName' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbView' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'category.title' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'category',
                        in: 'query',
                        description: 'Only the images of this category.',
                        required: false,
                        schema: ['type' => 'string', 'format' => 'uuid'],
                    ),
                    new Model\Parameter(
                        name: 'includeSubcategories',
                        in: 'query',
                        description: 'With `category`: the images of its whole branch.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: ImageCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/gallery/images',
            inputFormats: ['multipart' => ['multipart/form-data']],
            openapi: new Model\Operation(
                summary: 'Uploads an image into a category',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'imageFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Image (PNG or JPEG, max 5 MB, max 2560x1920px)',
                                    ],
                                    'categoryId' => ['type' => 'string', 'format' => 'uuid'],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: ImageUploadInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: ImageUploadProcessor::class,
        ),
        new Post(
            uriTemplate: '/gallery/images/{id}/image',
            inputFormats: ['multipart' => ['multipart/form-data']],
            requirements: ['id' => RouteRequirements::UUID],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Replaces the file of an image',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'imageFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Image (PNG or JPEG, max 5 MB, max 2560x1920px)',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: ImageFileInput::class,
            read: false,
            name: self::PREFIX_NAME . 'image',
            processor: ImageFileProcessor::class,
        ),
        new Patch(
            uriTemplate: '/gallery/images/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Moves an image to another category',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: ImagePatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: ImagePatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/gallery/images/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: ImageDeleteProcessor::class,
        ),
        new Patch(
            uriTemplate: '/gallery/images/{id}/increment',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Counts a view of an image',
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
            processor: ImageViewProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class GalleryImageResource
{
    private const string PREFIX_NAME = 'community-gallery-images-';

    #[Groups(['gallery_image:read'])]
    public string $id;

    #[Groups(['gallery_image:read'])]
    public string $categoryId;

    #[Groups(['gallery_image:read'])]
    public string $imageUrl;

    #[Groups(['gallery_image:read'])]
    public int $width;

    #[Groups(['gallery_image:read'])]
    public int $height;

    /** Poids du fichier, en octets. */
    #[Groups(['gallery_image:item:read'])]
    public int $weight;

    #[Groups(['gallery_image:read'])]
    public int $nbView;

    /** Compte de l'auteur, pour l'administrateur seulement ; absent si le compte a été supprimé. */
    #[Groups(['gallery_image:read'])]
    public ?string $userAccountId = null;

    #[Groups(['gallery_image:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['gallery_image:item:read'])]
    public DateTimeImmutable $updatedAt;
}
