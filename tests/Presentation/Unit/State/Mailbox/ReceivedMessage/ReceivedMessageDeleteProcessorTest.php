<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\UseCase\Command\DeleteReceivedMessage\DeleteReceivedMessageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageDeleteProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReceivedMessageDeleteProcessorTest extends TestCase
{
    use MailboxStateTestTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProcessTellsTheCommandWhoDeletes(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): null {
                $this->assertInstanceOf(DeleteReceivedMessageCommand::class, $command);
                $this->assertSame(self::COPY_ID, $command->receivedMessageId);
                $this->assertSame(self::RECIPIENT_ID, $command->memberId);

                return null;
            });

        new ReceivedMessageDeleteProcessor($this->commandBus, $this->currentMember())->process(null, $this->operation, ['id' => self::COPY_ID]);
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

        new ReceivedMessageDeleteProcessor($this->commandBus, $this->currentMember())->process(null, $this->operation, $uriVariables);
    }
}
