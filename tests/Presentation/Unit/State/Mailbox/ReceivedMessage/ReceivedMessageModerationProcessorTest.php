<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\ReceivedMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\ModerationResult;
use App\Application\Mailbox\UseCase\Command\ModerateReceivedMessages\ModerateReceivedMessagesCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\Dto\ReceivedMessage\ReceivedMessageModerationInput;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\ReceivedMessage\ReceivedMessageModerationProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ReceivedMessageModerationProcessorTest extends TestCase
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

    public function testProcessSendsTheBatchOfTheAuthenticatedMember(): void
    {
        $input = new ReceivedMessageModerationInput();
        $input->state = 'read';
        $input->messages = [self::COPY_ID];

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): ModerationResult {
                $this->assertInstanceOf(ModerateReceivedMessagesCommand::class, $command);
                $this->assertSame(self::RECIPIENT_ID, $command->memberId);
                $this->assertSame([self::COPY_ID], $command->receivedMessageIds);
                $this->assertSame('read', $command->state);

                return new ModerationResult(1, [self::COPY_ID]);
            });

        $resource = $this->processor()->process($input, $this->operation);

        $this->assertSame(1, $resource->count);
        $this->assertSame([self::COPY_ID], $resource->processedIds);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor()->process(new stdClass(), $this->operation);
    }

    private function processor(): ReceivedMessageModerationProcessor
    {
        return new ReceivedMessageModerationProcessor($this->commandBus, new MailboxResourcePresenter(), $this->currentMember());
    }
}
