<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Guestbook\Signature;

use ApiPlatform\Metadata\Operation;
use App\Application\Guestbook\UseCase\Command\DeleteSignature\DeleteSignatureCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Guestbook\State\Signature\SignatureDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SignatureDeleteProcessorTest extends TestCase
{
    private const string SIGNATURE_ID = '550e8400-e29b-41d4-a716-446655440000';

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private SignatureDeleteProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new SignatureDeleteProcessor($this->commandBus);
    }

    public function testProcessDispatchesDeleteSignature(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(DeleteSignatureCommand::class, $command);
                $this->assertSame(self::SIGNATURE_ID, $command->signatureId);

                return null;
            });

        $this->processor->process(null, $this->operation, ['id' => self::SIGNATURE_ID]);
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
