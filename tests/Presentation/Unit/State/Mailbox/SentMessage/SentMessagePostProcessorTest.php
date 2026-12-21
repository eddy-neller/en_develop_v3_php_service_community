<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Mailbox\SentMessage;

use ApiPlatform\Metadata\Operation;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Application\Mailbox\UseCase\Command\SendMessage\SendMessageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Mailbox\Dto\SentMessage\SentMessagePostInput;
use App\Presentation\Mailbox\Presenter\MailboxResourcePresenter;
use App\Presentation\Mailbox\State\SentMessage\SentMessagePostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Mailbox\MailboxStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class SentMessagePostProcessorTest extends TestCase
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

    public function testProcessSendsTheMessageFromTheAuthenticatedMember(): void
    {
        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): SentMessageItem {
                $this->assertInstanceOf(SendMessageCommand::class, $command);
                $this->assertSame(self::SENDER_ID, $command->senderId);
                $this->assertSame([self::RECIPIENT_ID], $command->recipientIds);
                $this->assertSame('Saturday', $command->subject);
                $this->assertSame('See you on Saturday?', $command->body);

                return $this->createSentItem();
            });

        $resource = $this->processor(self::SENDER_ID)->process($this->input(), $this->operation);

        $this->assertSame(self::MESSAGE_ID, $resource->id);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor(self::SENDER_ID)->process(new stdClass(), $this->operation);
    }

    /**
     * La règle `security` de l'opération a déjà écarté l'anonyme ; s'il passait, le firewall
     * répondrait 401.
     */
    public function testProcessDeniesAnAnonymousCaller(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(AccessDeniedException::class);

        $this->processor(null)->process($this->input(), $this->operation);
    }

    private function input(): SentMessagePostInput
    {
        $input = new SentMessagePostInput();
        $input->recipientIds = [self::RECIPIENT_ID];
        $input->subject = 'Saturday';
        $input->body = 'See you on Saturday?';

        return $input;
    }

    private function processor(?string $userAccountId): SentMessagePostProcessor
    {
        return new SentMessagePostProcessor($this->commandBus, new MailboxResourcePresenter(), $this->currentMember($userAccountId));
    }
}
