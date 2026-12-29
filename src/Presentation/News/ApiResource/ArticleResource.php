<?php

declare(strict_types=1);

namespace App\Presentation\News\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\News\Dto\Article\ArticleImageInput;
use App\Presentation\News\Dto\Article\ArticlePatchInput;
use App\Presentation\News\Dto\Article\ArticlePostInput;
use App\Presentation\News\State\Article\ArticleCollectionProvider;
use App\Presentation\News\State\Article\ArticleDeleteProcessor;
use App\Presentation\News\State\Article\ArticleGetProvider;
use App\Presentation\News\State\Article\ArticleImageProcessor;
use App\Presentation\News\State\Article\ArticlePatchProcessor;
use App\Presentation\News\State\Article\ArticlePostProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Article d'actualité. Contrat repris de `/api/news/articles` de l'API en_develop_v2, à ces écarts
 * près :
 *
 * - l'URL, sous `/api/community/news` ;
 * - la traduction : `title` et `content` se lisent dans la langue de `Accept-Language` (repli
 *   anglais), comme avant, mais s'**écrivent** en un objet par langue (`{"en": "…", "fr": "…"}`) ;
 * - un modérateur écrit aussi des articles, et retouche, illustre et supprime **les siens** ;
 *   l'administrateur seul publie, et retouche tous les articles ;
 * - un article naît en attente : il n'existe que pour l'administrateur et pour son auteur, absent
 *   des listes des autres, qui reçoivent 404 par son identifiant ;
 * - la liste se cherche (`q`) par titre et par contenu, anglais ou français, et par pseudo de
 *   l'auteur, sans casse ni accents obligatoires ;
 * - l'auteur est un identifiant de compte et son pseudo (`member`), plus l'IRI d'un utilisateur ;
 *   il disparaît quand le compte est supprimé, l'article reste.
 */
#[ApiResource(
    shortName: 'NewsArticle',
    operations: [
        new Get(
            uriTemplate: '/news/articles/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: ArticleGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/news/articles/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'The administrator revises any article and alone publishes; a moderator revises the articles they wrote. An article without an image cannot be published (409). Each translated field (title, content) is replaced as a whole: a language left out is deleted.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: ArticlePatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: ArticlePatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/news/articles/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                description: 'Deletes the article and its comments. The administrator deletes any article; a moderator, the articles they wrote.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: ArticleDeleteProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/news/articles',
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
                                'nbComment' => ['type' => 'string', 'enum' => ['asc', 'desc']],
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
                        description: 'Filters what the caller may see: visitors only see published articles, authors also see their pending ones, administrators see all of them.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the title and the content in every language, and the username of the author, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: ArticleCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/news/articles',
            openapi: new Model\Operation(
                summary: 'Writes a NewsArticle, pending until the administrator publishes it',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: ArticlePostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: ArticlePostProcessor::class,
        ),
        new Post(
            uriTemplate: '/news/articles/{id}/image',
            inputFormats: ['multipart' => ['multipart/form-data']],
            requirements: ['id' => RouteRequirements::UUID],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Uploads the image of a NewsArticle',
                description: 'PNG or JPEG, at most 2 MB and 1280x960 pixels. Replaces the previous image. The administrator illustrates any article; a moderator, the articles they wrote.',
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
            security: "is_granted('ROLE_MODERATEUR')",
            input: ArticleImageInput::class,
            read: false,
            name: self::PREFIX_NAME . 'image',
            processor: ArticleImageProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ArticleResource
{
    private const string PREFIX_NAME = 'community-news-articles-';

    #[Groups(['news_article:read'])]
    public string $id;

    /** Dans la langue de la requête, ou en anglais. */
    #[Groups(['news_article:read'])]
    public string $title;

    #[Groups(['news_article:read'])]
    public string $slug;

    /** Dans la langue de la requête, ou en anglais. */
    #[Groups(['news_article:item:read'])]
    public string $content;

    #[Groups(['news_article:read'])]
    public int $nbComment;

    #[Groups(['news_article:read'])]
    public ?string $imageUrl = null;

    /**
     * L'auteur : `{"userAccountId": "…", "username": "…"}`. `null` si son compte a été supprimé ;
     * `username` est `null` tant que son pseudo n'est pas arrivé ici par le bus.
     *
     * @var array{userAccountId: string, username: string|null}|null
     */
    #[Groups(['news_article:read'])]
    public ?array $member = null;

    /** Pour l'administrateur et l'auteur seulement (`NewsResourcePresenter`). */
    #[Groups(['news_article:read'])]
    public ?bool $published = null;

    /**
     * Toutes les traductions, pour le formulaire d'édition, à l'administrateur et à l'auteur :
     * `{"title": {"en": "…", "fr": "…"}, "content": {"en": "…"}}`.
     *
     * @var array<string, array<string, string>>|null
     */
    #[Groups(['news_article:item:read'])]
    public ?array $translations = null;

    #[Groups(['news_article:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['news_article:item:read'])]
    public DateTimeImmutable $updatedAt;
}
