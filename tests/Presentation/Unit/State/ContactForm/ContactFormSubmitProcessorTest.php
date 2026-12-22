<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\ContactForm;

use ApiPlatform\Metadata\Operation;
use App\Application\ContactForm\UseCase\Command\SubmitContactForm\SubmitContactFormCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\ContactForm\Dto\ContactFormInput;
use App\Presentation\ContactForm\State\ContactFormSubmitProcessor;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ContactFormSubmitProcessorTest extends TestCase
{
    private CommandBusInterface&MockObject $commandBus;

    private Operation&MockObject $operation;

    private ContactFormSubmitProcessor $processor;

    protected function setUp(): void
    {
        $this->commandBus = $this->createMock(CommandBusInterface::class);
        $this->operation = $this->createMock(Operation::class);
        $this->operation->expects($this->never())->method('getName');

        $this->processor = new ContactFormSubmitProcessor($this->commandBus);
    }

    public function testProcessDispatchesSubmitContactForm(): void
    {
        $input = new ContactFormInput();
        $input->name = 'Ada Lovelace';
        $input->email = 'ada@example.com';
        $input->subject = 'Une question';
        $input->message = 'Bonjour, une question sur le site.';

        $this->commandBus->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(static fn (SubmitContactFormCommand $command): bool => 'Ada Lovelace' === $command->name
                && 'ada@example.com' === $command->email
                && 'Une question' === $command->subject
                && 'Bonjour, une question sur le site.' === $command->message));

        $this->processor->process($input, $this->operation);
    }

    public function testProcessThrowsOnInvalidInput(): void
    {
        $this->commandBus->expects($this->never())->method('dispatch');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(PresentationErrorCode::INVALID_INPUT->value);

        $this->processor->process(new stdClass(), $this->operation);
    }
}
