<?php

declare(strict_types=1);

namespace App\Presentation\News\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\OpenApi\Model;
use App\Presentation\News\Dto\Comment\CommentPatchInput;
use App\Presentation\News\Dto\Comment\CommentPostInput;
use App\Presentation\News\State\Comment\CommentCollectionProvider;
use App\Presentation\News\State\Comment\CommentDeleteProcessor;
use App\Presentation\News\State\Comment\CommentGetProvider;
use App\Presentation\News\State\Comment\CommentPatchProcessor;
use App\Presentation\News\State\Comment\CommentPostProcessor;
use App\Presentation\Shared\RouteRequirements;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Commentaire d'un article. Contrat repris de `/api/news/comments` de l'API en_develop_v2, à ces
 * écarts près :
 *
 * - l'URL, sous `/api/community/news` ;
 * - l'article est un identifiant (`articleId`), plus une IRI, et le filtre `article` de la liste
 *   est obligatoire : une liste de tous les commentaires de tous les articles ne servait à rien ;
 * - l'auteur est un identifiant de compte et son profil public (`member`) : pseudo, citation,
 *   signature, userbar. Ni avatar ni rôles, que ce service ne connaît pas. Il disparaît quand le
 *   compte est supprimé, le commentaire reste ;
 * - l'auteur supprime aussi son commentaire, plus seulement un modérateur ;
 * - un commentaire ne s'écrit que sous un article publié.
 *
 * Un commentaire seul (`GET /news/comments/{id}`) est réservé à son auteur et aux modérateurs : il
 * sert le formulaire qui le corrige.
 */
#[ApiResource(
    shortName: 'NewsComment',
    operations: [
        new Get(
            uriTemplate: '/news/comments/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Opens a NewsComment to edit it: its author or a moderator only',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            name: self::PREFIX_NAME . 'get',
            provider: CommentGetProvider::class,
        ),
        new Patch(
            uriTemplate: '/news/comments/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                description: 'Its author or a moderator only.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: CommentPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: CommentPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/news/comments/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                description: 'Its author or a moderator only.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: CommentDeleteProcessor::class,
        ),
        new GetCollection(
            uriTemplate: '/news/comments',
            openapi: new Model\Operation(
                summary: 'Lists the comments of an article, oldest first',
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: CommentCollectionProvider::class,
            parameters: [
                'article' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'uuid'],
                    description: 'The article whose comments are listed. Under an article the caller may not see, there is nothing (404).',
                    required: true,
                    constraints: [new Assert\NotBlank(), new Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)],
                ),
            ],
        ),
        new Post(
            uriTemplate: '/news/comments',
            openapi: new Model\Operation(
                summary: 'Comments a published NewsArticle',
                security: [['JWT' => []]]
            ),
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            input: CommentPostInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: CommentPostProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class CommentResource
{
    private const string PREFIX_NAME = 'community-news-comments-';

    #[Groups(['news_comment:read'])]
    public string $id;

    #[Groups(['news_comment:read'])]
    public string $articleId;

    #[Groups(['news_comment:read'])]
    public string $content;

    /**
     * L'auteur et son profil public :
     * `{"userAccountId": "…", "username": "…", "quote": "…", "signature": "…", "userbarUrl": "…"}`.
     * `null` si son compte a été supprimé ; tout sauf `userAccountId` est `null` tant que son profil
     * n'est pas arrivé ici par le bus.
     *
     * @var array{userAccountId: string, username: string|null, quote: string|null, signature: string|null, userbarUrl: string|null}|null
     */
    #[Groups(['news_comment:read'])]
    public ?array $member = null;

    #[Groups(['news_comment:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['news_comment:read'])]
    public DateTimeImmutable $updatedAt;
}
