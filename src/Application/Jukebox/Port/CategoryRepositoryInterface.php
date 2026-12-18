<?php

declare(strict_types=1);

namespace App\Application\Jukebox\Port;

use App\Domain\Jukebox\Exception\CategoryNotEmptyException;
use App\Domain\Jukebox\Exception\CategoryTitleAlreadyUsedException;
use App\Domain\Jukebox\Model\Category;
use App\Domain\Jukebox\ValueObject\CategoryId;
use App\Domain\Jukebox\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\ValueObject\Slug;

interface CategoryRepositoryInterface
{
    public function nextIdentity(): CategoryId;

    /**
     * Réserve l'arbre jusqu'à la fin de la transaction en cours. À prendre **avant** `findAll()`
     * dans toute écriture qui dépend de la forme de l'arbre (créer, déplacer, supprimer) : deux
     * déplacements croisés lus sans lui passeraient chacun le contrôle de cycle.
     *
     * Hors transaction, il ne réserve rien : le verrou tombe avec la requête.
     */
    public function lockTree(): void;

    /**
     * Tout l'arbre, en une requête, avec le nombre de morceaux de chaque catégorie. Triées par
     * intitulé : c'est l'ordre des frères et sœurs.
     *
     * @return list<Category>
     */
    public function findAll(): array;

    public function findById(CategoryId $id): ?Category;

    /**
     * @throws CategoryTitleAlreadyUsedException si une écriture concurrente a pris l'intitulé ou le slug
     */
    public function add(Category $category): void;

    /**
     * N'écrit jamais le nombre de morceaux : seul `SongRepositoryInterface` le modifie.
     *
     * @throws CategoryTitleAlreadyUsedException si une écriture concurrente a pris l'intitulé ou le slug
     */
    public function save(Category $category): void;

    /**
     * @throws CategoryNotEmptyException si un morceau ou une sous-catégorie est arrivé depuis la lecture
     */
    public function delete(Category $category): void;

    /**
     * Une autre catégorie (que `$except`) porte-t-elle déjà cet intitulé ou ce slug ?
     */
    public function isTitleOrSlugTaken(CategoryTitle $title, Slug $slug, ?CategoryId $except = null): bool;
}
