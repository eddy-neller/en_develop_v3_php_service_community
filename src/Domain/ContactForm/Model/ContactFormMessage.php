<?php

declare(strict_types=1);

namespace App\Domain\ContactForm\Model;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Domain\ContactForm\ValueObject\ContactFormMessageId;
use App\Domain\ContactForm\ValueObject\MessageBody;
use App\Domain\ContactForm\ValueObject\SenderEmail;
use App\Domain\ContactForm\ValueObject\SenderName;
use App\Domain\ContactForm\ValueObject\Subject;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Message envoyé par le formulaire de contact du site, à l'attention de son administrateur.
 *
 * Le formulaire n'exige aucun compte. Le message **n'est pas conservé** : ce service n'en garde que
 * le fait, `ContactFormSubmittedEvent`, qui passe par l'outbox. Sa seule raison d'être est l'e-mail
 * que le futur service Notification enverra ; d'ici là, rien n'est envoyé
 * (`docs/contact_form.md`).
 */
final class ContactFormMessage
{
    use DomainEventTrait;

    private function __construct(
        private readonly ContactFormMessageId $id,
        private readonly SenderName $senderName,
        private readonly SenderEmail $senderEmail,
        private readonly Subject $subject,
        private readonly MessageBody $body,
        private readonly DateTimeImmutable $submittedAt,
    ) {
    }

    public static function submit(
        ContactFormMessageId $id,
        SenderName $senderName,
        SenderEmail $senderEmail,
        Subject $subject,
        MessageBody $body,
        DateTimeImmutable $now,
    ): self {
        $message = new self($id, $senderName, $senderEmail, $subject, $body, $now);
        $message->recordEvent(new ContactFormSubmittedEvent($id, $senderName, $senderEmail, $subject, $body, $now));

        return $message;
    }

    public function getId(): ContactFormMessageId
    {
        return $this->id;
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

    public function getSubmittedAt(): DateTimeImmutable
    {
        return $this->submittedAt;
    }
}
