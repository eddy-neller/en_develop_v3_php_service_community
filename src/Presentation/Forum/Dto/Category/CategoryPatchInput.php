<?php

declare(strict_types=1);

namespace App\Presentation\Forum\Dto\Category;

use App\Presentation\Shared\RouteRequirements;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Pour `description` et `parentId`, `null` est une valeur : retirer la description, remonter la
 * catégorie à la racine. Un champ absent, lui, ne change rien. Les deux ne se distinguent qu'au
 * moment où le serializer écrit le champ : les setters retiennent donc ce qu'il a écrit.
 */
final class CategoryPatchInput
{
    #[Groups(['forum_category:write'])]
    #[Assert\Length(
        min: 2,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The name must be at least {{ limit }} characters long.',
        maxMessage: 'The name must be at most {{ limit }} characters long.'
    )]
    public ?string $name = null;

    /** Rang parmi ses sœurs, à partir de 1. */
    #[Groups(['forum_category:write'])]
    #[Assert\Positive]
    public ?int $position = null;

    #[Groups(['forum_category:write'])]
    #[Assert\Length(
        min: 2,
        max: 200,
        normalizer: 'trim',
        minMessage: 'The description must be at least {{ limit }} characters long.',
        maxMessage: 'The description must be at most {{ limit }} characters long.'
    )]
    private ?string $description = null;

    #[Groups(['forum_category:write'])]
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Uuid(versions: RouteRequirements::UUID_VERSIONS)]
    private ?string $parentId = null;

    private bool $descriptionSent = false;

    private bool $parentIdSent = false;

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
        $this->descriptionSent = true;
    }

    public function getParentId(): ?string
    {
        return $this->parentId;
    }

    public function setParentId(?string $parentId): void
    {
        $this->parentId = $parentId;
        $this->parentIdSent = true;
    }

    public function isDescriptionSent(): bool
    {
        return $this->descriptionSent;
    }

    public function isParentIdSent(): bool
    {
        return $this->parentIdSent;
    }
}
