<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Contact\Contact;

use ApiPlatform\Metadata\Operation;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\UseCase\Command\RequestContact\RequestContactCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Contact\Dto\Contact\ContactPostInput;
use App\Presentation\Contact\Presenter\ContactResourcePresenter;
use App\Presentation\Contact\State\Contact\ContactPostProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Tests\Presentation\Unit\State\Contact\ContactStateTestTrait;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ContactPostProcessorTest extends TestCase
{
    use ContactStateTestTrait;

    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');
    }

    public function testProcessSendsTheRequestFromTheAuthenticatedMember(): void
    {
        $input = new ContactPostInput();
        $input->recipientId = self::RECIPIENT_ID;

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(function ($command): ContactItem {
                $this->assertInstanceOf(RequestContactCommand::class, $command);
                $this->assertSame(self::REQUESTER_ID, $command->requesterId);
                $this->assertSame(self::RECIPIENT_ID, $command->recipientId);

                return $this->createContactItem();
            });

        $resource = $this->processor()->process($input, $this->operation);

        $this->assertSame(self::CONTACT_ID, $resource->id);
        $this->assertSame('asked', $resource->state);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor()->process(new stdClass(), $this->operation);
    }

    private function processor(): ContactPostProcessor
    {
        return new ContactPostProcessor($this->commandBus, new ContactResourcePresenter(), $this->currentMember());
    }
}
