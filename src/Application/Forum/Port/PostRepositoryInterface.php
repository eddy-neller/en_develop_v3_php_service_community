<?php

declare(strict_types=1);

namespace App\Application\Forum\Port;

use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\PostId;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Chaque réponse ajoutée ou supprimée tient à jour, dans la même transaction, les compteurs et le
 * dernier message de son sujet et de sa catégorie, et le nombre de messages de son auteur. Le
 * message initial s'écrit avec son sujet (`TopicRepositoryInterface::open()`).
 */
interface PostRepositoryInterface
{
    public function nextIdentity(): PostId;

    /**
     * @throws TopicNotFoundException si le sujet a été supprimé depuis la lecture
     */
    public function add(Post $reply): void;

    /**
     * N'écrit que le texte et l'auteur : aucun compteur ne change.
     */
    public function save(Post $post): void;

    /**
     * Sans effet sur un message déjà supprimé.
     */
    public function delete(Post $post): void;

    public function findById(PostId $id): ?Post;

    /**
     * Les messages d'un sujet, du plus ancien au plus récent : le message initial d'abord.
     *
     * @return array{items: list<Post>, totalItems: int, totalPages: int}
     */
    public function listByTopic(TopicId $topicId, int $page, int $itemsPerPage): array;

    /**
     * @return list<Post>
     */
    public function findByAuthor(AuthorId $authorId): array;

    /**
     * Le compte a été supprimé : son nombre de messages disparaît avec lui. Ses messages restent,
     * anonymes, et ne sont plus comptés à personne.
     */
    public function forgetAuthorStats(AuthorId $authorId): void;
}
