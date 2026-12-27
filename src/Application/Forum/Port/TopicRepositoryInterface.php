<?php

declare(strict_types=1);

namespace App\Application\Forum\Port;

use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Model\Post;
use App\Domain\Forum\Model\Topic;
use App\Domain\Forum\ValueObject\AuthorId;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * Chaque écriture de sujet tient à jour, dans la même transaction, les compteurs et le dernier
 * message de sa catégorie, et le nombre de messages de ses auteurs.
 *
 * Les écritures verrouillent toujours le sujet d'abord, puis ses catégories par identifiant
 * croissant : deux écritures ne s'attendent jamais l'une l'autre en sens inverse.
 */
interface TopicRepositoryInterface
{
    public function nextIdentity(): TopicId;

    /**
     * Le sujet et son message initial, ensemble : la catégorie compte un sujet et un message de
     * plus, son dernier message est celui-ci, et l'auteur compte un message de plus.
     *
     * @throws CategoryNotFoundException si la catégorie a été supprimée depuis la lecture
     */
    public function open(Topic $topic, Post $initialPost): void;

    /**
     * Un sujet qui a changé de catégorie emporte ses compteurs de l'une à l'autre, et le dernier
     * message des deux est recalculé.
     *
     * @throws CategoryNotFoundException si la nouvelle catégorie a été supprimée depuis la lecture
     */
    public function save(Topic $topic): void;

    /**
     * Le sujet part avec tous ses messages : sa catégorie perd un sujet et ses messages, chaque
     * auteur perd les messages qu'il y avait écrits.
     */
    public function delete(Topic $topic): void;

    public function findById(TopicId $id): ?Topic;

    /**
     * Le sujet, ligne verrouillée jusqu'à la fin de la transaction en cours : une réponse, une
     * suppression ou un déplacement simultanés attendent. À prendre avant de décider sur son état
     * (fermé ou non) : lu sans verrou, il pourrait être fermé entre la lecture et l'écriture.
     */
    public function findByIdForUpdate(TopicId $id): ?Topic;

    /**
     * La même chose pour un lot, lignes verrouillées dans l'ordre des identifiants : deux lots qui se
     * recouvrent s'attendent au lieu de s'interbloquer.
     *
     * @param list<TopicId> $ids
     *
     * @return array<string, Topic> indexé par identifiant ; un sujet inconnu n'y est pas
     */
    public function findByIdsForUpdate(array $ids): array;

    /**
     * Une page de sujets : épinglés d'abord, puis du dernier message le plus récent au plus ancien.
     *
     * @param list<CategoryId>|null $categoryIds `null` : tout le forum ; sinon, les sujets rangés dans l'une d'elles
     * @param bool|null             $pinned      `null` : épinglés ou non
     * @param bool|null             $closed      `null` : fermés ou non
     * @param string|null           $search      texte à trouver dans le titre ou le pseudo de l'auteur, sans casse ni accents obligatoires
     *
     * @return array{items: list<Topic>, totalItems: int, totalPages: int}
     */
    public function list(?array $categoryIds, ?bool $pinned, ?bool $closed, ?string $search, int $page, int $itemsPerPage): array;

    /**
     * Tous les sujets d'un auteur, lignes verrouillées dans l'ordre des identifiants, comme un lot.
     *
     * @return list<Topic>
     */
    public function findByAuthorForUpdate(AuthorId $authorId): array;

    /**
     * Ajoute une vue, en une seule requête atomique.
     *
     * @return bool `false` si aucun sujet ne porte cet identifiant
     */
    public function incrementViewCount(TopicId $id): bool;
}
