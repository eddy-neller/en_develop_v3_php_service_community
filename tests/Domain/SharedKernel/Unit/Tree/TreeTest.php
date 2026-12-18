<?php

declare(strict_types=1);

namespace App\Tests\Domain\SharedKernel\Unit\Tree;

use App\Domain\SharedKernel\Tree\Tree;
use App\Domain\SharedKernel\Tree\TreeNode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TreeTest extends TestCase
{
    /**
     * ```text
     * art
     * ├── painting
     * │   ├── oil
     * │   │   └── portrait
     * │   └── watercolor
     * └── sculpture
     * nature
     * ```.
     */
    private function tree(): Tree
    {
        return Tree::fromNodes([
            new TreeNode('art', null),
            new TreeNode('painting', 'art'),
            new TreeNode('oil', 'painting'),
            new TreeNode('portrait', 'oil'),
            new TreeNode('watercolor', 'painting'),
            new TreeNode('sculpture', 'art'),
            new TreeNode('nature', null),
        ]);
    }

    public function testItKnowsItsNodes(): void
    {
        $tree = $this->tree();

        $this->assertTrue($tree->has('oil'));
        $this->assertFalse($tree->has('music'));
    }

    public function testParentAndChildrenFollowTheList(): void
    {
        $tree = $this->tree();

        $this->assertSame('painting', $tree->parentOf('oil'));
        $this->assertNull($tree->parentOf('art'));
        $this->assertNull($tree->parentOf('music'));
        $this->assertSame(['oil', 'watercolor'], $tree->childrenOf('painting'));
        $this->assertSame([], $tree->childrenOf('portrait'));
    }

    public function testAncestorsGoFromTheParentToTheRoot(): void
    {
        $tree = $this->tree();

        $this->assertSame(['oil', 'painting', 'art'], $tree->ancestorsOf('portrait'));
        $this->assertSame([], $tree->ancestorsOf('nature'));
    }

    public function testDescendantsCoverTheWholeBranchBreadthFirst(): void
    {
        $tree = $this->tree();

        $this->assertSame(['painting', 'sculpture', 'oil', 'watercolor', 'portrait'], $tree->descendantsOf('art'));
        $this->assertSame([], $tree->descendantsOf('nature'));
    }

    public function testDepthCountsTheAncestors(): void
    {
        $tree = $this->tree();

        $this->assertSame(0, $tree->depthOf('art'));
        $this->assertSame(3, $tree->depthOf('portrait'));
    }

    /**
     * @return iterable<string, array{string, string|null, bool}>
     */
    public static function moves(): iterable
    {
        yield 'to the root' => ['oil', null, false];
        yield 'under a sibling branch' => ['oil', 'sculpture', false];
        yield 'under another tree' => ['painting', 'nature', false];
        yield 'under its own parent' => ['oil', 'painting', false];
        yield 'under itself' => ['oil', 'oil', true];
        yield 'under its child' => ['painting', 'oil', true];
        yield 'under a distant descendant' => ['art', 'portrait', true];
    }

    #[DataProvider('moves')]
    public function testWouldCreateCycle(string $id, ?string $newParentId, bool $expected): void
    {
        $this->assertSame($expected, $this->tree()->wouldCreateCycle($id, $newParentId));
    }

    /**
     * Un parent absent de la liste arrête la remontée sans erreur.
     */
    public function testAnOrphanStopsAtItsMissingParent(): void
    {
        $tree = Tree::fromNodes([new TreeNode('oil', 'painting')]);

        $this->assertSame(['painting'], $tree->ancestorsOf('oil'));
        $this->assertSame(['oil'], $tree->childrenOf('painting'));
    }

    /**
     * L'application empêche les cycles, mais une base corrompue ne doit pas faire boucler une lecture.
     */
    public function testTraversalsTerminateOnACorruptedCycle(): void
    {
        $tree = Tree::fromNodes([
            new TreeNode('a', 'c'),
            new TreeNode('b', 'a'),
            new TreeNode('c', 'b'),
        ]);

        $this->assertSame(['c', 'b'], $tree->ancestorsOf('a'));
        $this->assertSame(['b', 'c'], $tree->descendantsOf('a'));
        $this->assertTrue($tree->wouldCreateCycle('a', 'b'));
    }

    /**
     * Aucune récursion : une branche très profonde se parcourt sans épuiser la pile.
     */
    public function testAVeryDeepBranchIsWalkedWithoutRecursion(): void
    {
        $nodes = [new TreeNode('n0', null)];
        for ($index = 1; $index < 10000; ++$index) {
            $nodes[] = new TreeNode('n' . $index, 'n' . ($index - 1));
        }

        $tree = Tree::fromNodes($nodes);

        $this->assertSame(9999, $tree->depthOf('n9999'));
        $this->assertCount(9999, $tree->descendantsOf('n0'));
        $this->assertTrue($tree->wouldCreateCycle('n0', 'n9999'));
    }

    public function testANodeCannotAppearTwice(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The node "a" appears twice in the tree.');

        Tree::fromNodes([new TreeNode('a', null), new TreeNode('a', null)]);
    }
}
