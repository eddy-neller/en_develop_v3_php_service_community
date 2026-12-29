<?php

declare(strict_types=1);

namespace App\Application\News\Port;

use App\Domain\News\Model\Article;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\ArticleTitle;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\SharedKernel\ValueObject\Slug;

interface ArticleRepositoryInterface
{
    public function nextIdentity(): ArticleId;

    /**
     * Les articles que ce lecteur peut voir : les publiés, les siens, ou tous. Même règle que
     * `Article::isVisibleTo()`, traduite en requête pour que la pagination porte dessus.
     *
     * @param AuthorId|null               $viewer            `null` : visiteur anonyme
     * @param bool                        $canSeeUnpublished vrai pour un administrateur : il voit tout
     * @param bool|null                   $published         filtre appliqué à ce que le lecteur voit ; `null` : publiés ou non
     * @param string|null                 $search            texte à trouver dans le titre ou le contenu, en toute langue, ou dans le pseudo de l'auteur, sans casse ni accents obligatoires
     * @param array<string, 'ASC'|'DESC'> $orderBy           champs de `DisplayListArticleQuery::SORT_FIELDS`
     *
     * @return array{items: list<Article>, totalItems: int, totalPages: int}
     */
    public function list(
        ?AuthorId $viewer,
        bool $canSeeUnpublished,
        ?bool $published,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array;

    public function add(Article $article): void;

    public function save(Article $article): void;

    /**
     * Ses commentaires disparaissent avec lui, dans la même requête.
     */
    public function delete(Article $article): void;

    public function findById(ArticleId $id): ?Article;

    /**
     * Relit en verrouillant la ligne jusqu'à la fin de la transaction. À employer dès que le fichier
     * change ou disparaît : deux envois simultanés remplaceraient sinon le même, et l'un des deux
     * nouveaux resterait stocké sans que rien ne l'efface.
     */
    public function findByIdForUpdate(ArticleId $id): ?Article;

    /**
     * Tous les articles de cet auteur, publiés ou non.
     *
     * @return list<Article>
     */
    public function findByAuthor(AuthorId $authorId): array;

    /**
     * Un autre article (que `$except`) porte-t-il déjà ce titre anglais ou ce slug ?
     */
    public function isTitleOrSlugTaken(ArticleTitle $title, Slug $slug, ?ArticleId $except = null): bool;
}
