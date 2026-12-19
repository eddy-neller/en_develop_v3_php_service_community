<?php

declare(strict_types=1);

namespace App\Application\News\Port;

use App\Domain\News\Model\Comment;
use App\Domain\News\ValueObject\ArticleId;
use App\Domain\News\ValueObject\AuthorId;
use App\Domain\News\ValueObject\CommentId;

/**
 * Chaque commentaire ajouté ou supprimé corrige le nombre de commentaires de son article, dans la
 * même transaction et par un incrément SQL : l'article n'est jamais chargé pour cela.
 */
interface CommentRepositoryInterface
{
    public function nextIdentity(): CommentId;

    /**
     * Les commentaires d'un article, du plus ancien au plus récent.
     *
     * @return array{items: list<Comment>, totalItems: int, totalPages: int}
     */
    public function listByArticle(ArticleId $articleId, int $page, int $itemsPerPage): array;

    /**
     * Ajoute un au compteur de l'article.
     */
    public function add(Comment $comment): void;

    public function save(Comment $comment): void;

    /**
     * Retire un au compteur de l'article ; sans effet sur un commentaire déjà supprimé.
     */
    public function delete(Comment $comment): void;

    public function findById(CommentId $id): ?Comment;

    /**
     * Tous les commentaires de cet auteur, sous tous les articles.
     *
     * @return list<Comment>
     */
    public function findByAuthor(AuthorId $authorId): array;
}
