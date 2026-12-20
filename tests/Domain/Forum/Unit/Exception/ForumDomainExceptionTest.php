<?php

declare(strict_types=1);

namespace App\Tests\Domain\Forum\Unit\Exception;

use App\Domain\Forum\Exception\CategoryNameAlreadyUsedException;
use App\Domain\Forum\Exception\CategoryNotEmptyException;
use App\Domain\Forum\Exception\CategoryNotFoundException;
use App\Domain\Forum\Exception\ForumDomainException;
use App\Domain\Forum\Exception\PostNotFoundException;
use App\Domain\Forum\Exception\TopicNotFoundException;
use App\Domain\SharedKernel\Exception\ConflictInterface;
use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Le code HTTP d'une exception se déduit de son interface (`exception_to_status`) : une exception
 * rangée dans la mauvaise catégorie rendrait un 400 au lieu d'un 404 ou d'un 409, sans erreur.
 * Celles qui ne sont levées que par la persistance ou les cas d'usage sont vérifiées ici.
 */
final class ForumDomainExceptionTest extends TestCase
{
    public function testNotFoundExceptionsAreEntitiesNotFound(): void
    {
        $exceptions = [
            'Forum category not found.' => new CategoryNotFoundException(),
            'Topic not found.' => new TopicNotFoundException(),
            'Post not found.' => new PostNotFoundException(),
        ];

        foreach ($exceptions as $message => $exception) {
            $this->assertInstanceOf(ForumDomainException::class, $exception);
            $this->assertInstanceOf(EntityNotFoundInterface::class, $exception);
            $this->assertSame($message, $exception->getMessage());
        }
    }

    public function testNameAlreadyUsedIsAConflict(): void
    {
        $exception = new CategoryNameAlreadyUsedException();

        $this->assertInstanceOf(ConflictInterface::class, $exception);
        $this->assertSame('A sibling forum category already has this name.', $exception->getMessage());
    }

    public function testStillUsedKeepsTheRefusalOfTheForeignKey(): void
    {
        $previous = new RuntimeException('foreign key violation');

        $exception = CategoryNotEmptyException::stillUsed($previous);

        $this->assertInstanceOf(ConflictInterface::class, $exception);
        $this->assertSame('This category is no longer empty. Move or delete its content first.', $exception->getMessage());
        $this->assertSame($previous, $exception->getPrevious());
    }
}
