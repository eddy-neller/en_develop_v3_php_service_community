<?php

declare(strict_types=1);

namespace App\Presentation\ContactForm\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\ContactForm\UseCase\Command\SubmitContactForm\SubmitContactFormCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\ContactForm\Dto\ContactFormInput;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class ContactFormSubmitProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        if (!$data instanceof ContactFormInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new SubmitContactFormCommand(
            name: $data->name,
            email: $data->email,
            subject: $data->subject,
            message: $data->message,
        ));
    }
}
