<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\Event;

use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use App\Domain\SharedKernel\Event\DomainEventIdentityTrait;
use DateTimeImmutable;

/**
 * Message déposé par le formulaire de contact du site.
 *
 * Seul événement de ce service à porter des données personnelles (nom et adresse de l'expéditeur,
 * son message) : sa réaction en a besoin, puisqu'elle les transmettra au futur service Notification,
 * qui enverra l'e-mail. Elles restent hors des logs : `LogDomainEventHandler` n'écrit que les
 * identifiants, et l'adaptateur de publication de même.
 */
final readonly class ContactFormSubmittedEvent implements ContactFormDomainEventInterface
{
    use DomainEventIdentityTrait;

    public function __construct(
        private ContactFormMessageId $contactFormMessageId,
        private SenderName $senderName,
        private SenderEmail $senderEmail,
        private Subject $subject,
        private MessageBody $body,
        private DateTimeImmutable $occurredOn,
    ) {
        $this->eventId = self::generateEventId();
    }

    public function getContactFormMessageId(): ContactFormMessageId
    {
        return $this->contactFormMessageId;
    }

    public function getSenderName(): SenderName
    {
        return $this->senderName;
    }

    public function getSenderEmail(): SenderEmail
    {
        return $this->senderEmail;
    }

    public function getSubject(): Subject
    {
        return $this->subject;
    }

    public function getBody(): MessageBody
    {
        return $this->body;
    }

    public function aggregateId(): string
    {
        return $this->contactFormMessageId->toString();
    }

    public function occurredOn(): DateTimeImmutable
    {
        return $this->occurredOn;
    }

    public function eventName(): string
    {
        return 'community.contact_form.submitted';
    }
}
