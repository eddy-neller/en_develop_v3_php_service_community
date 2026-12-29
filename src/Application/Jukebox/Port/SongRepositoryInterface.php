<?php

declare(strict_types=1);

namespace App\Application\Jukebox\Port;

use App\Domain\Jukebox\Exception\CategoryNotFoundException;
use App\Domain\Jukebox\Model\Song;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\SongId;

/**
 * Chaque écriture de morceau tient à jour, dans la même transaction, le nombre de morceaux de sa
 * catégorie : `add()` l'augmente, `delete()` le diminue, `save()` le reporte d'une catégorie à
 * l'autre quand le morceau a changé de catégorie.
 */
interface SongRepositoryInterface
{
    public function nextIdentity(): SongId;

    /**
     * @param CategoryId|null             $category             `null` : tous les morceaux
     * @param bool                        $includeSubcategories avec les morceaux de toute la branche sous `$category`
     * @param string|null                 $search               texte à trouver dans le titre, sans casse ni accents obligatoires
     * @param array<string, 'ASC'|'DESC'> $orderBy              champs de `DisplayListSongQuery::SORT_FIELDS`
     *
     * @return array{items: list<Song>, totalItems: int, totalPages: int}
     */
    public function list(
        ?CategoryId $category,
        bool $includeSubcategories,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array;

    /**
     * Tous les morceaux rangés directement dans la catégorie, sans pagination, les plus écoutés
     * d'abord.
     *
     * @return list<Song>
     */
    public function findByCategory(CategoryId $category): array;

    /**
     * @throws CategoryNotFoundException si la catégorie a été supprimée depuis la lecture
     */
    public function add(Song $song): void;

    /**
     * @throws CategoryNotFoundException si la nouvelle catégorie a été supprimée depuis la lecture
     */
    public function save(Song $song): void;

    public function delete(Song $song): void;

    public function findById(SongId $id): ?Song;

    /**
     * Relit en verrouillant la ligne jusqu'à la fin de la transaction. À employer dès que le fichier
     * change ou disparaît : deux envois simultanés remplaceraient sinon le même, et l'un des deux
     * nouveaux resterait stocké sans que rien ne l'efface.
     */
    public function findByIdForUpdate(SongId $id): ?Song;

    /**
     * Ajoute une écoute, en une seule requête atomique.
     *
     * @return bool `false` si aucun morceau ne porte cet identifiant
     */
    public function incrementListenCount(SongId $id): bool;
}
