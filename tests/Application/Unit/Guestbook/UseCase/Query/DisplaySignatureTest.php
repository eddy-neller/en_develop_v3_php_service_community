<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Guestbook\UseCase\Query;

use App\Application\Guestbook\Port\SignatureRepositoryInterface;
use App\Application\Guestbook\UseCase\Query\DisplaySignature\DisplaySignatureQuery;
use App\Application\Guestbook\UseCase\Query\DisplaySignature\DisplaySignatureQueryHandler;
use App\Domain\Guestbook\Exception\SignatureNotFoundException;
use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureAuthor;
use App\Domain\Guestbook\ValueObject\SignatureId;
use App\Domain\Guestbook\ValueObject\SignatureMessage;
use DateTimeImmutable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DisplaySignatureTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private SignatureRepositoryInterface&MockObject $repository;

    private DisplaySignatureQueryHandler $handler;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SignatureRepositoryInterface::class);
        $this->handler = new DisplaySignatureQueryHandler($this->repository);
    }

    public function testHandleReturnsTheSignature(): void
    {
        $createdAt = new DateTimeImmutable('2025-01-01 10:00:00');
        $updatedAt = new DateTimeImmutable('2025-01-02 10:00:00');

        $this->repository->expects($this->once())
            ->method('findById')
            ->with($this->callback(static fn (SignatureId $id): bool => $id->equals(SignatureId::fromString(self::SIGNATURE_ID))))
            ->willReturn(Signature::reconstitute(
                id: SignatureId::fromString(self::SIGNATURE_ID),
                author: SignatureAuthor::fromString('Eddy'),
                message: SignatureMessage::fromString('Bravo pour le site'),
                createdAt: $createdAt,
                updatedAt: $updatedAt,
            ));

        $item = $this->handler->handle(new DisplaySignatureQuery(self::SIGNATURE_ID));

        $this->assertSame(self::SIGNATURE_ID, $item->id);
        $this->assertSame('Eddy', $item->author);
        $this->assertSame('Bravo pour le site', $item->message);
        $this->assertSame($createdAt, $item->createdAt);
        $this->assertSame($updatedAt, $item->updatedAt);
    }

    public function testHandleThrowsWhenSignatureNotFound(): void
    {
        $this->repository->expects($this->once())->method('findById')->willReturn(null);

        $this->expectException(SignatureNotFoundException::class);
        $this->expectExceptionMessage('Signature not found.');

        $this->handler->handle(new DisplaySignatureQuery(self::SIGNATURE_ID));
    }

    public function testQueryIsCachedUnderTheGuestbookTag(): void
    {
        $this->repository->expects($this->never())->method($this->anything());
        $query = new DisplaySignatureQuery(self::SIGNATURE_ID);

        $this->assertSame('guestbook-signature-item-' . self::SIGNATURE_ID, $query->cacheKey());
        $this->assertSame(3600, $query->cacheTtl());
        $this->assertSame(['guestbook-signatures'], $query->cacheTags());
    }
}
