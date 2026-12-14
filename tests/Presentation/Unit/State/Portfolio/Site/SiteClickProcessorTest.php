<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Portfolio\Site;

use ApiPlatform\Metadata\Operation;
use App\Application\Portfolio\UseCase\Command\RecordSiteClick\RecordSiteClickCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Portfolio\State\Site\SiteClickProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SiteClickProcessorTest extends TestCase
{
    private const string SITE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SiteClickProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SiteClickProcessor($this->commandBus);
    }

    public function testProcessDispatchesRecordSiteClick(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(RecordSiteClickCommand::class, $command);
                $this->assertSame(self::SITE_ID, $command->siteId);

                return null;
            });

        $this->processor->process(null, $this->operation, ['id' => self::SITE_ID]);
    }

    public static function provideInvalidUriVariables(): iterable
    {
        yield 'missing id' => [[]];
        yield 'empty id' => [['id' => '']];
        yield 'non string id' => [['id' => 123]];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    #[DataProvider('provideInvalidUriVariables')]
    public function testProcessThrowsOnInvalidId(array $uriVariables): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(null, $this->operation, $uriVariables);
    }
}
