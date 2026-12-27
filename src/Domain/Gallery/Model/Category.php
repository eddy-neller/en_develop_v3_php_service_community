<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Model;

use App\Domain\Gallery\Event\CategoryCreatedEvent;
use App\Domain\Gallery\Event\CategoryDeletedEvent;
use App\Domain\Gallery\Event\CategoryMovedEvent;
use App\Domain\Gallery\Event\CategoryRevisedEvent;
use App\Domain\Gallery\Exception\CategoryCycleException;
use App\Domain\Gallery\Exception\CategoryNotEmptyException;
use App\Domain\Gallery\ValueObject\CategoryDescription;
use App\Domain\Gallery\ValueObject\CategoryId;
use App\Domain\Gallery\ValueObject\CategoryTitle;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;

/**
 * Catégorie de la galerie, dans un arbre sans limite de profondeur.
 *
 * Elle ne connaît que son parent : ni chemin, ni niveau, ni bornes de nested set. Tout ce qui
 * dépend de l'arbre entier (profondeur, branche, cycle) se lit sur un `Tree` construit à partir de
 * toutes les catégories, que l'application charge sous verrou avant de déplacer.
 *
 * Le nombre d'images directes (`imageCount`) est **lu, jamais écrit** par cet agrégat : la
 * persistance le tient à jour à chaque écriture d'image, par incrément SQL, et ne le relit pas dans
 * une sauvegarde de la catégorie. Une correction de la catégorie ne peut donc jamais l'écraser.
 */
final class Category
{
    use DomainEventTrait;

    private function __construct(
        private readonly CategoryId $id,
        private CategoryTitle $title,
        private Slug $slug,
        private ?CategoryDescription $description,
        private ?CategoryId $parentId,
        private readonly int $imageCount,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * L'existence du parent se vérifie avant, sur l'arbre : une catégorie neuve n'a pas de
     * descendante, elle ne peut donc pas fermer de boucle.
     */
    public static function create(
        CategoryId $id,
        CategoryTitle $title,
        Slug $slug,
        ?CategoryDescription $description,
        ?CategoryId $parentId,
        DateTimeImmutable $now,
    ): self {
        $category = new self(
            id: $id,
            title: $title,
            slug: $slug,
            description: $description,
            parentId: $parentId,
            imageCount: 0,
            createdAt: $now,
            updatedAt: $now,
        );

        $category->recordEvent(new CategoryCreatedEvent($id, $now));

        return $category;
    }

    public static function reconstitute(
        CategoryId $id,
        CategoryTitle $title,
        Slug $slug,
        ?CategoryDescription $description,
        ?CategoryId $parentId,
        int $imageCount,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertImageCountNotNegative($imageCount);

        return new self(
            id: $id,
            title: $title,
            slug: $slug,
            description: $description,
            parentId: $parentId,
            imageCount: $imageCount,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Nouvel intitulé. Le slug le suit : l'un ne se donne jamais sans l'autre. Une correction qui
     * ne change rien n'enregistre aucun fait.
     */
    public function retitle(CategoryTitle $title, Slug $slug, DateTimeImmutable $now): void
    {
        if ($title->equals($this->title) && $slug->equals($this->slug)) {
            return;
        }

        $this->title = $title;
        $this->slug = $slug;
        $this->touch($now);
        $this->recordEvent(new CategoryRevisedEvent($this->id, $now));
    }

    /**
     * Nouvelle description ; `null` la retire.
     */
    public function describe(?CategoryDescription $description, DateTimeImmutable $now): void
    {
        if ($this->sameDescription($description)) {
            return;
        }

        $this->description = $description;
        $this->touch($now);
        $this->recordEvent(new CategoryRevisedEvent($this->id, $now));
    }

    /**
     * Place la catégorie, et toute sa branche, sous un autre parent ; `null` la remonte à la racine.
     *
     * L'arbre doit avoir été lu sous verrou : deux déplacements croisés lus sans lui pourraient
     * chacun passer ce contrôle, et fermer ensemble une boucle.
     *
     * @throws CategoryCycleException si le nouveau parent est la catégorie ou l'une de ses descendantes
     */
    public function moveUnder(?CategoryId $parentId, Tree $tree, DateTimeImmutable $now): void
    {
        if ($this->sameParent($parentId)) {
            return;
        }

        $this->assertNoCycle($parentId, $tree);

        $previousParentId = $this->parentId;
        $this->parentId = $parentId;
        $this->touch($now);
        $this->recordEvent(new CategoryMovedEvent($this->id, $previousParentId, $parentId, $now));
    }

    /**
     * Les sous-catégories se lisent sur l'arbre, les images sur le compteur de la catégorie. Une
     * image déposée entre cette lecture et le commit est arrêtée par la clé étrangère.
     *
     * @throws CategoryNotEmptyException tant qu'il reste des sous-catégories ou des images
     */
    public function delete(Tree $tree, DateTimeImmutable $now): void
    {
        $this->assertEmpty($tree);

        $this->recordEvent(new CategoryDeletedEvent($this->id, $now));
    }

    public function getId(): CategoryId
    {
        return $this->id;
    }

    public function getTitle(): CategoryTitle
    {
        return $this->title;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function getDescription(): ?CategoryDescription
    {
        return $this->description;
    }

    public function getParentId(): ?CategoryId
    {
        return $this->parentId;
    }

    /**
     * Images rangées directement dans la catégorie, sans celles de ses sous-catégories.
     */
    public function getImageCount(): int
    {
        return $this->imageCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function sameParent(?CategoryId $parentId): bool
    {
        if (!$parentId instanceof CategoryId || !$this->parentId instanceof CategoryId) {
            return $parentId === $this->parentId;
        }

        return $parentId->equals($this->parentId);
    }

    private function sameDescription(?CategoryDescription $description): bool
    {
        if (!$description instanceof CategoryDescription || !$this->description instanceof CategoryDescription) {
            return $description === $this->description;
        }

        return $description->equals($this->description);
    }

    private static function assertImageCountNotNegative(int $imageCount): void
    {
        if ($imageCount < 0) {
            throw new LogicException(sprintf('A category cannot hold %d images.', $imageCount));
        }
    }

    private function assertNoCycle(?CategoryId $parentId, Tree $tree): void
    {
        if ($tree->wouldCreateCycle($this->id->toString(), $parentId?->toString())) {
            throw CategoryCycleException::create();
        }
    }

    private function assertEmpty(Tree $tree): void
    {
        if ([] !== $tree->childrenOf($this->id->toString())) {
            throw CategoryNotEmptyException::hasSubcategories();
        }

        if ($this->imageCount > 0) {
            throw CategoryNotEmptyException::hasImages();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
