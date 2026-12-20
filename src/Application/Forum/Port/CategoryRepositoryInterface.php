<?php

declare(strict_types=1);

namespace App\Application\Forum\Port;

use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\Model\Category;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\SharedKernel\ValueObject\Slug;

/**
 * Les rangs d'une fratrie se suivent sans trou, de 1 : la persistance décale les sœurs quand une
 * catégorie arrive (`add()`), change de parent ou de rang (`save()`), ou part (`delete()`).
 */
interface CategoryRepositoryInterface
{
    public function nextIdentity(): CategoryId;

    /**
     * Réserve la disposition des catégories (parents et rangs) jusqu'à la fin de la transaction en
     * cours. À prendre **avant** `findAll()` dans toute écriture qui en dépend (créer, déplacer,
     * reclasser, supprimer) : deux reclassements lus sans lui donneraient deux catégories au même
     * rang.
     */
    public function lockLayout(): void;

    /**
     * Toutes les catégories, en une requête : racines et sous-catégories, chacune avec son nombre
     * de sujets directs. Triées par rang dans leur fratrie.
     *
     * @return list<Category>
     */
    public function findAll(): array;

    public function findById(CategoryId $id): ?Category;

    /**
     * Pousse d'un rang les sœurs placées à son rang ou après.
     *
     * @throws CategoryNameAlreadyUsedException si une écriture concurrente a pris le nom ou le slug
     */
    public function add(Category $category): void;

    /**
     * Referme le trou laissé dans l'ancienne fratrie et ouvre la place dans la nouvelle quand la
     * catégorie change de parent ou de rang. N'écrit jamais le nombre de sujets ni le dernier
     * message : seuls `TopicRepositoryInterface` et `PostRepositoryInterface` les tiennent.
     *
     * @throws CategoryNameAlreadyUsedException si une écriture concurrente a pris le nom ou le slug
     */
    public function save(Category $category): void;

    /**
     * Referme le trou laissé dans sa fratrie.
     *
     * @throws CategoryNotEmptyException si un sujet ou une sous-catégorie est arrivé depuis la lecture
     */
    public function delete(Category $category): void;

    /**
     * Une sœur (autre que `$except`) porte-t-elle déjà ce nom ou ce slug sous ce parent ?
     *
     * @param CategoryId|null $parentId `null` : parmi les racines
     */
    public function isNameOrSlugTaken(?CategoryId $parentId, CategoryName $name, Slug $slug, ?CategoryId $except = null): bool;
}
