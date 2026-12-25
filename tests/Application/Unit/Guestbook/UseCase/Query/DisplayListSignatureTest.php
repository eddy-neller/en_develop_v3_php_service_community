<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Guestbook\UseCase\Query;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\UseCase\Query\DisplayListSignature\DisplayListSignatureQuery;
use App\Application\Guestbook\UseCase\Query\DisplayListSignature\DisplayListSignatureQueryHandler;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DisplayListSignatureTest extends TestCase
{
    private SignatureRepositoryInterface&MockObject $repository;

    private DisplayListSignatureQueryHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SignatureRepositoryInterface::class);
        $this->handler = new DisplayListSignatureQueryHandler($this->repository);
    }

    public function testHandleListsTheNewestSignaturesFirstByDefault(): void
    {
        $this->repository->expects($this->once())
            ->method('list')
            ->with(null, ['createdAt' => 'DESC'], 1, 30)
            ->willReturn([
                'items' => [$this->createSignature('550e8400-e29b-41d4-a716-446655440000')],
                'totalItems' => 1,
                'totalPages' => 1,
            ]);

        $list = $this->handler->handle(new DisplayListSignatureQuery());

        $this->assertCount(1, $list->items);
        $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $list->items[0]->id);
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
    }

    public function testHandlePassesSearchOrderAndPaginationToTheRepository(): void
    {
        $this->repository->expects($this->once())
            ->method('list')
            ->with('café', ['createdAt' => 'ASC'], 3, 2)
            ->willReturn(['items' => [], 'totalItems' => 4, 'totalPages' => 2]);

        $list = $this->handler->handle(new DisplayListSignatureQuery(page: '3', itemsPerPage: '2', orderBy: ['createdAt' => 'ASC'], search: ' café '));

        $this->assertSame([], $list->items);
        $this->assertSame(4, $list->totalItems);
        $this->assertSame(2, $list->totalPages);
    }

    public function testHandleIgnoresABlankSearch(): void
    {
        $this->repository->expects($this->once())
            ->method('list')
            ->with(null, ['createdAt' => 'DESC'], 1, 30)
            ->willReturn(['items' => [], 'totalItems' => 0, 'totalPages' => 0]);

        $this->assertSame([], $this->handler->handle(new DisplayListSignatureQuery(search: '  '))->items);
    }

    public function testQueryIsCachedUnderTheGuestbookTag(): void
    {
        $this->repository->expects($this->never())->method($this->anything());
        $query = new DisplayListSignatureQuery(page: '1', itemsPerPage: '10', orderBy: ['createdAt' => 'DESC']);

        $this->assertStringStartsWith('guestbook-signature-list-', $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['guestbook-signatures'], $query->cacheTags());
    }

    public function testCacheKeyDependsOnPaginationOrderAndSearch(): void
    {
        $this->repository->expects($this->never())->method($this->anything());
        $base = new DisplayListSignatureQuery(page: '1', itemsPerPage: '10', orderBy: ['createdAt' => 'DESC']);

        $this->assertSame($base->cacheKey(), new DisplayListSignatureQuery(page: '1', itemsPerPage: '10', orderBy: ['createdAt' => 'DESC'])->cacheKey());
        $this->assertNotSame($base->cacheKey(), new DisplayListSignatureQuery(page: '2', itemsPerPage: '10', orderBy: ['createdAt' => 'DESC'])->cacheKey());
        $this->assertNotSame($base->cacheKey(), new DisplayListSignatureQuery(page: '1', itemsPerPage: '10', orderBy: ['createdAt' => 'ASC'])->cacheKey());
        $this->assertNotSame($base->cacheKey(), new DisplayListSignatureQuery(page: '1', itemsPerPage: '10', orderBy: ['createdAt' => 'DESC'], search: 'café')->cacheKey());
    }

    private function createSignature(string $id): Signature
    {
        return Signature::reconstitute(
            id: SignatureId::fromString($id),
            author: SignatureAuthor::fromString('Eddy'),
            message: SignatureMessage::fromString('Bravo pour le site'),
            createdAt: new DateTimeImmutable('2025-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2025-01-01 10:00:00'),
        );
    }
}
