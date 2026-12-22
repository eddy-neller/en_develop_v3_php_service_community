<?php

declare(strict_types=1);

namespace App\Application\ContactForm\UseCase\Command\SubmitContactForm;

use App\Application\ContactForm\Port\ContactFormMessageIdGeneratorInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\ContactForm\Model\ContactFormMessage;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;

/**
 * Dépose un message du formulaire de contact.
 *
 * Rien n'est écrit en base hors de l'outbox : la transaction ne porte que l'événement, pour que le
 * message ne soit jamais perdu entre la réponse 204 et sa transmission.
 */
final readonly class SubmitContactFormCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ContactFormMessageIdGeneratorInterface $idGenerator,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(SubmitContactFormCommand $command): void
    {
        $message = ContactFormMessage::submit(
            id: $this->idGenerator->nextIdentity(),
            senderName: SenderName::fromString($command->name),
            senderEmail: SenderEmail::fromString($command->email),
            subject: Subject::fromString($command->subject),
            body: MessageBody::fromString($command->message),
            now: $this->clock->now(),
        );

        $this->transactional->transactional(function () use ($message): void {
            $this->eventBus->publishAll($message->releaseEvents());
        });
    }
}
