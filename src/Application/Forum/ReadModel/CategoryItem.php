<?php

declare(strict_types=1);

namespace App\Application\Forum\ReadModel;

use DateTimeImmutable;

/**
 * Une catégorie et son activité. Une racine additionne celle de ses sous-catégories dans ses
 * totaux et son dernier message ; une sous-catégorie n'a que la sienne.
 */
final readonly class CategoryItem
{
    /**
     * @param int<1, max>        $position        rang parmi ses sœurs, à partir de 1
     * @param int<0, max>        $topicCount      sujets rangés directement dans la catégorie (stocké)
     * @param int<0, max>        $postCount       messages de ces sujets (stocké)
     * @param int<0, max>        $totalTopicCount sujets de la catégorie et de ses sous-catégories (calculé)
     * @param int<0, max>        $totalPostCount  messages de la catégorie et de ses sous-catégories (calculé)
     * @param LastPost|null      $lastPost        le plus récent de la catégorie et de ses sous-catégories
     * @param list<CategoryItem> $children        sous-catégories, par rang
     */
    public function __construct(
        public string $id,
        public ?string $parentId,
        public string $name,
        public string $slug,
        public ?string $description,
        public int $position,
        public int $topicCount,
        public int $postCount,
        public int $totalTopicCount,
        public int $totalPostCount,
        public ?LastPost $lastPost,
        public array $children,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * La même catégorie, avec une partie seulement de ses sous-catégories. Ses totaux ne changent
     * pas : ils comptent toute la branche.
     *
     * @param list<CategoryItem> $children
     */
    public function withChildren(array $children): self
    {
        return new self(
            id: $this->id,
            parentId: $this->parentId,
            name: $this->name,
            slug: $this->slug,
            description: $this->description,
            position: $this->position,
            topicCount: $this->topicCount,
            postCount: $this->postCount,
            totalTopicCount: $this->totalTopicCount,
            totalPostCount: $this->totalPostCount,
            lastPost: $this->lastPost,
            children: $children,
            createdAt: $this->createdAt,
            updatedAt: $this->updatedAt,
        );
    }
}
