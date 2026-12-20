<?php

declare(strict_types=1);

namespace App\Application\Forum\UseCase\Command\UpdateCategory;

use App\Application\Shared\CQRS\Command\CommandInterface;

/**
 * Un `null` ne dit pas toujours la même chose : pour le nom et le rang, c'est un champ absent du
 * PATCH ; pour la description et le parent, `null` est une valeur (retirer la description, remonter
 * à la racine). Ces deux-là disent donc à part s'ils changent.
 */
final readonly class UpdateCategoryCommand implements CommandInterface
{
    /**
     * @param int|null $position rang parmi ses sœurs, à partir de 1 ; sous un nouveau parent, `null` : la dernière place
     */
    public function __construct(
        public string $categoryId,
        public ?string $name = null,
        public bool $changeDescription = false,
        public ?string $description = null,
        public bool $changeParent = false,
        public ?string $parentId = null,
        public ?int $position = null,
    ) {
    }
}
