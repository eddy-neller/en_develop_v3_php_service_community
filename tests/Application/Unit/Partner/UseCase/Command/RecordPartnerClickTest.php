<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Partner\UseCase\Command;

use App\Application\Partner\Port\PartnerRepositoryInterface;
use App\Application\Partner\UseCase\Command\RecordPartnerClick\RecordPartnerClickCommand;
use App\Application\Partner\UseCase\Command\RecordPartnerClick\RecordPartnerClickCommandHandler;
use App\Domain\Partner\Exception\PartnerNotFoundException;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class RecordPartnerClickTest extends TestCase
{
    private const string PARTNER_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testHandleIncrementsTheCounterWithoutLoadingThePartner(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('incrementClickCount')
            ->with($this->callback(static fn (PartnerId $id): bool => $id->equals(PartnerId::fromString(self::PARTNER_ID))))
            ->willReturn(true);
        $repository->expects($this->never())->method('findById');
        $repository->expects($this->never())->method('save');

        new RecordPartnerClickCommandHandler($repository)->handle(new RecordPartnerClickCommand(self::PARTNER_ID));
    }

    public function testHandleThrowsWhenNoPublishedPartnerMatches(): void
    {
        $repository = $this->createStub(PartnerRepositoryInterface::class);
        $repository->method('incrementClickCount')->willReturn(false);

        $this->expectException(PartnerNotFoundException::class);

        new RecordPartnerClickCommandHandler($repository)->handle(new RecordPartnerClickCommand(self::PARTNER_ID));
    }

    public function testHandleRejectsAnInvalidIdentifier(): void
    {
        $repository = $this->createMock(PartnerRepositoryInterface::class);
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(InvalidUuidException::class);

        new RecordPartnerClickCommandHandler($repository)->handle(new RecordPartnerClickCommand('not-a-uuid'));
    }
}
