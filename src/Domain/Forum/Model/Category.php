<?php

declare(strict_types=1);

namespace App\Domain\Forum\Model;

use App\Domain\Forum\Event\CategoryCreatedEvent;
use App\Domain\Forum\Event\CategoryDeletedEvent;
use App\Domain\Forum\Event\CategoryMovedEvent;
use App\Domain\Forum\Event\CategoryRepositionedEvent;
use App\Domain\Forum\Event\CategoryRevisedEvent;
use App\Domain\Forum\Exception\CategoryDepthException;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\ValueObject\CategoryDescription;
use App\Domain\Forum\ValueObject\CategoryId;
use App\Domain\Forum\ValueObject\CategoryName;
use App\Domain\Forum\ValueObject\CategoryPosition;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use App\Domain\SharedKernel\ValueObject\Slug;
use DateTimeImmutable;
use LogicException;

/**
 * Catégorie du forum, sur le modèle de Discourse : une **racine**, ou une **sous-catégorie** d'une
 * racine, jamais plus bas. Les sujets se rangent dans l'une comme dans l'autre.
 *
 * Elle remplace le couple Catégorie → Thème de l'API en_develop_v2, où la catégorie n'était qu'un
 * intitulé qui regroupait des thèmes : un thème y devient une sous-catégorie, son sous-titre la
 * description.
 *
 * Le rang (`position`) ordonne les catégories d'une même fratrie, de 1 sans trou. Le cas d'usage le
 * choisit sous verrou, et la persistance décale les voisines.
 *
 * Le nombre de sujets rangés directement ici (`topicCount`) est **lu, jamais écrit** par cet
 * agrégat : la persistance le tient à jour à chaque sujet ouvert, déplacé ou supprimé, par un
 * incrément SQL, et ne le relit pas dans une sauvegarde de la catégorie.
 */
final class Category
{
    use DomainEventTrait;

    private function __construct(
        private readonly CategoryId $id,
        private ?CategoryId $parentId,
        private CategoryName $name,
        private Slug $slug,
        private ?CategoryDescription $description,
        private CategoryPosition $position,
        private readonly int $topicCount,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * @param Category|null $parent `null` pour une racine
     *
     * @throws CategoryDepthException si le parent est déjà une sous-catégorie
     */
    public static function create(
        CategoryId $id,
        ?self $parent,
        CategoryName $name,
        Slug $slug,
        ?CategoryDescription $description,
        CategoryPosition $position,
        DateTimeImmutable $now,
    ): self {
        $parent?->assertCanHoldSubcategories();

        $category = new self(
            id: $id,
            parentId: $parent?->getId(),
            name: $name,
            slug: $slug,
            description: $description,
            position: $position,
            topicCount: 0,
            createdAt: $now,
            updatedAt: $now,
        );

        $category->recordEvent(new CategoryCreatedEvent($id, $now));

        return $category;
    }

    public static function reconstitute(
        CategoryId $id,
        ?CategoryId $parentId,
        CategoryName $name,
        Slug $slug,
        ?CategoryDescription $description,
        CategoryPosition $position,
        int $topicCount,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        self::assertTopicCountNotNegative($topicCount);

        return new self(
            id: $id,
            parentId: $parentId,
            name: $name,
            slug: $slug,
            description: $description,
            position: $position,
            topicCount: $topicCount,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Nouveau nom. Le slug le suit : l'un ne se donne jamais sans l'autre. Une correction qui ne
     * change rien n'enregistre aucun fait.
     */
    public function rename(CategoryName $name, Slug $slug, DateTimeImmutable $now): void
    {
        if ($name->equals($this->name) && $slug->equals($this->slug)) {
            return;
        }

        $this->name = $name;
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
     * Place la catégorie sous une autre racine, ou la remonte à la racine (`null`), au rang donné
     * dans sa nouvelle fratrie : la dernière place, choisie par le cas d'usage.
     *
     * @param Category|null $parent           la nouvelle racine, ou `null`
     * @param bool          $hasSubcategories vrai si la catégorie a elle-même des sous-catégories
     *
     * @throws CategoryDepthException si la catégorie descendrait à un troisième niveau
     */
    public function moveUnder(?self $parent, bool $hasSubcategories, CategoryPosition $position, DateTimeImmutable $now): void
    {
        $parentId = $parent?->getId();

        if ($this->sameParent($parentId)) {
            return;
        }

        if ($parent instanceof self) {
            $this->assertNotItsOwnParent($parent);
            $parent->assertCanHoldSubcategories();
            $this->assertCanBecomeASubcategory($hasSubcategories);
        }

        $previousParentId = $this->parentId;
        $this->parentId = $parentId;
        $this->position = $position;
        $this->touch($now);
        $this->recordEvent(new CategoryMovedEvent($this->id, $previousParentId, $parentId, $now));
    }

    /**
     * Nouveau rang parmi ses sœurs, déjà ramené par le cas d'usage dans la fratrie
     * (`CategoryPosition::atMost()`).
     */
    public function reposition(CategoryPosition $position, DateTimeImmutable $now): void
    {
        if ($position->equals($this->position)) {
            return;
        }

        $this->position = $position;
        $this->touch($now);
        $this->recordEvent(new CategoryRepositionedEvent($this->id, $now));
    }

    /**
     * Un sujet ouvert entre cette lecture et le commit est arrêté par la clé étrangère.
     *
     * @throws CategoryNotEmptyException tant qu'il reste des sous-catégories ou des sujets
     */
    public function delete(bool $hasSubcategories, DateTimeImmutable $now): void
    {
        $this->assertEmpty($hasSubcategories);

        $this->recordEvent(new CategoryDeletedEvent($this->id, $now));
    }

    /**
     * Seule une racine accueille des sous-catégories.
     *
     * @throws CategoryDepthException si cette catégorie est déjà une sous-catégorie
     */
    public function assertCanHoldSubcategories(): void
    {
        if (!$this->isRoot()) {
            throw CategoryDepthException::parentIsSubcategory();
        }
    }

    public function isRoot(): bool
    {
        return !$this->parentId instanceof CategoryId;
    }

    public function getId(): CategoryId
    {
        return $this->id;
    }

    public function getParentId(): ?CategoryId
    {
        return $this->parentId;
    }

    public function getName(): CategoryName
    {
        return $this->name;
    }

    public function getSlug(): Slug
    {
        return $this->slug;
    }

    public function getDescription(): ?CategoryDescription
    {
        return $this->description;
    }

    public function getPosition(): CategoryPosition
    {
        return $this->position;
    }

    /**
     * Sujets rangés directement dans la catégorie, sans ceux de ses sous-catégories.
     */
    public function getTopicCount(): int
    {
        return $this->topicCount;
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

    private static function assertTopicCountNotNegative(int $topicCount): void
    {
        if ($topicCount < 0) {
            throw new LogicException(sprintf('A category cannot hold %d topics.', $topicCount));
        }
    }

    private function assertNotItsOwnParent(self $parent): void
    {
        if ($parent->getId()->equals($this->id)) {
            throw CategoryDepthException::parentIsItself();
        }
    }

    private function assertCanBecomeASubcategory(bool $hasSubcategories): void
    {
        if ($hasSubcategories) {
            throw CategoryDepthException::hasSubcategories();
        }
    }

    private function assertEmpty(bool $hasSubcategories): void
    {
        if ($hasSubcategories) {
            throw CategoryNotEmptyException::hasSubcategories();
        }

        if ($this->topicCount > 0) {
            throw CategoryNotEmptyException::hasTopics();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
