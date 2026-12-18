<?php

declare(strict_types=1);

namespace App\Domain\SharedKernel\Tree;

use LogicException;

/**
 * Un arbre d'identifiants, construit depuis une liste plate `(id, parentId)` : ce que stocke une
 * table qui ne connaît que le parent de chaque ligne (catégories de la galerie, du jukebox…).
 *
 * Les parcours sont **itératifs et retiennent les nœuds visités**. Ils terminent donc quelle que
 * soit la profondeur, sans récursion PHP, et même sur une base corrompue qui contiendrait un cycle :
 * le parcours s'arrête au premier nœud déjà vu au lieu de boucler. C'est l'application qui empêche
 * les cycles (`wouldCreateCycle()`), mais une lecture ne doit pas dépendre de ce qu'elle a réussi.
 *
 * Un parent absent de la liste (une ligne orpheline) est traité comme une racine qui n'aurait pas
 * été chargée : il figure dans les ancêtres, sans aller plus haut.
 */
final readonly class Tree
{
    /**
     * @param array<string, string|null>  $parents  parent de chaque nœud, dans l'ordre de la liste
     * @param array<string, list<string>> $children enfants de chaque nœud, dans l'ordre de la liste
     */
    private function __construct(
        private array $parents,
        private array $children,
    ) {
    }

    /**
     * @param iterable<TreeNode> $nodes
     */
    public static function fromNodes(iterable $nodes): self
    {
        $parents = [];
        $children = [];

        foreach ($nodes as $node) {
            if (array_key_exists($node->id, $parents)) {
                throw new LogicException(sprintf('The node "%s" appears twice in the tree.', $node->id));
            }

            $parents[$node->id] = $node->parentId;

            if (null !== $node->parentId) {
                $children[$node->parentId][] = $node->id;
            }
        }

        return new self($parents, $children);
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->parents);
    }

    public function parentOf(string $id): ?string
    {
        return $this->parents[$id] ?? null;
    }

    /**
     * @return list<string> les enfants directs, dans l'ordre de la liste
     */
    public function childrenOf(string $id): array
    {
        return $this->children[$id] ?? [];
    }

    /**
     * @return list<string> les ancêtres, du parent à la racine
     */
    public function ancestorsOf(string $id): array
    {
        $ancestors = [];
        $visited = [$id => true];
        $current = $this->parentOf($id);

        while (null !== $current && !isset($visited[$current])) {
            $ancestors[] = $current;
            $visited[$current] = true;
            $current = $this->parentOf($current);
        }

        return $ancestors;
    }

    /**
     * @return list<string> toute la branche sous le nœud, lui exclu, en largeur d'abord
     */
    public function descendantsOf(string $id): array
    {
        $descendants = [];
        $visited = [$id => true];
        $queue = $this->childrenOf($id);

        // Un curseur plutôt qu'`array_shift()`, qui renumérote la file à chaque appel.
        for ($cursor = 0; isset($queue[$cursor]); ++$cursor) {
            $current = $queue[$cursor];

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;
            $descendants[] = $current;
            array_push($queue, ...$this->childrenOf($current));
        }

        return $descendants;
    }

    /**
     * 0 pour une racine.
     */
    public function depthOf(string $id): int
    {
        return count($this->ancestorsOf($id));
    }

    /**
     * Vrai si placer `$id` sous `$newParentId` fermerait une boucle : le nouveau parent est le nœud
     * lui-même, ou l'un de ses descendants. Passer à la racine (`null`) n'en crée jamais.
     */
    public function wouldCreateCycle(string $id, ?string $newParentId): bool
    {
        if (null === $newParentId) {
            return false;
        }

        return $newParentId === $id || in_array($id, $this->ancestorsOf($newParentId), true);
    }
}
