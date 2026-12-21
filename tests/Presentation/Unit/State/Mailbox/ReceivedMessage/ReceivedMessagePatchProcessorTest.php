<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\UseCase\Command\ChangeReceivedMessageState\ChangeReceivedMessageStateCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\Dto\ReceivedMessage\ReceivedMessagePatchInput;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessagePatchProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ReceivedMessagePatchProcessorTest extends TestCase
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

    public function testProcessSendsTheStateChosenByTheAuthenticatedMember(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): ReceivedMessageItem {
                $this->assertInstanceOf(ChangeReceivedMessageStateCommand::class, $command);
                $this->assertSame(self::COPY_ID, $command->receivedMessageId);
                $this->assertSame(self::RECIPIENT_ID, $command->memberId);
                $this->assertSame('archived', $command->state);

                return $this->createReceivedItem('archived');
            });

        $resource = $this->processor()->process($this->input(), $this->operation, ['id' => self::COPY_ID]);

        $this->assertSame('archived', $resource->state);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor()->process(new stdClass(), $this->operation, ['id' => self::COPY_ID]);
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

        $this->processor()->process($this->input(), $this->operation, $uriVariables);
    }

    private function input(): ReceivedMessagePatchInput
    {
        $input = new ReceivedMessagePatchInput();
        $input->state = 'archived';

        return $input;
    }

    private function processor(): ReceivedMessagePatchProcessor
    {
        return new ReceivedMessagePatchProcessor($this->commandBus, new MailboxResourcePresenter(), $this->currentMember());
    }
}
