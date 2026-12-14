<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Portfolio\UseCase\Command;

use App\Application\Portfolio\Port\SiteRepositoryInterface;
use App\Application\Portfolio\UseCase\Command\RecordSiteClick\RecordSiteClickCommand;
use App\Application\Portfolio\UseCase\Command\RecordSiteClick\RecordSiteClickCommandHandler;
use App\Domain\Portfolio\Exception\SiteNotFoundException;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\SharedKernel\Exception\InvalidUuidException;
use PHPUnit\Framework\TestCase;

final class RecordSiteClickTest extends TestCase
{
    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    public function testHandleIncrementsTheCounterWithoutLoadingTheSite(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('incrementClickCount')
            ->with($this->callback(static fn (SiteId $id): bool => $id->equals(SiteId::fromString(self::SITE_ID))))
            ->willReturn(true);
        $repository->expects($this->never())->method('findById');
        $repository->expects($this->never())->method('save');

        new RecordSiteClickCommandHandler($repository)->handle(new RecordSiteClickCommand(self::SITE_ID));
    }

    public function testHandleThrowsWhenNoPublishedSiteMatches(): void
    {
        $repository = $this->createStub(SiteRepositoryInterface::class);
        $repository->method('incrementClickCount')->willReturn(false);

        $this->expectException(SiteNotFoundException::class);

        new RecordSiteClickCommandHandler($repository)->handle(new RecordSiteClickCommand(self::SITE_ID));
    }

    public function testHandleRejectsAnInvalidIdentifier(): void
    {
        $repository = $this->createMock(SiteRepositoryInterface::class);
        $repository->expects($this->never())->method('incrementClickCount');

        $this->expectException(InvalidUuidException::class);

        new RecordSiteClickCommandHandler($repository)->handle(new RecordSiteClickCommand('not-a-uuid'));
    }
}
