<?php

declare(strict_types=1);

namespace App\Application\Gallery\Port;

use App\Domain\Gallery\Exception\CategoryNotFoundException;
use App\Domain\Gallery\Model\Image;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\ImageId;

/**
 * Chaque écriture d'image tient à jour, dans la même transaction, le nombre d'images de sa
 * catégorie : `add()` l'augmente, `delete()` le diminue, `save()` le reporte d'une catégorie à
 * l'autre quand l'image a changé de catégorie.
 */
interface ImageRepositoryInterface
{
    public function nextIdentity(): ImageId;

    /**
     * @param CategoryId|null             $category             `null` : toutes les images
     * @param bool                        $includeSubcategories avec les images de toute la branche sous `$category`
     * @param array<string, 'ASC'|'DESC'> $orderBy              champs de `DisplayListImageQuery::SORT_FIELDS`
     *
     * @return array{items: list<Image>, totalItems: int, totalPages: int}
     */
    public function list(
        ?CategoryId $category,
        bool $includeSubcategories,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array;

    /**
     * @throws CategoryNotFoundException si la catégorie a été supprimée depuis la lecture
     */
    public function add(Image $image): void;

    /**
     * @throws CategoryNotFoundException si la nouvelle catégorie a été supprimée depuis la lecture
     */
    public function save(Image $image): void;

    public function delete(Image $image): void;

    public function findById(ImageId $id): ?Image;

    /**
     * Relit en verrouillant la ligne jusqu'à la fin de la transaction. À employer dès que le fichier
     * change ou disparaît : deux envois simultanés remplaceraient sinon le même, et l'un des deux
     * nouveaux resterait stocké sans que rien ne l'efface.
     */
    public function findByIdForUpdate(ImageId $id): ?Image;

    /**
     * Ajoute une vue, en une seule requête atomique.
     *
     * @return bool `false` si aucune image ne porte cet identifiant
     */
    public function incrementViewCount(ImageId $id): bool;
}
