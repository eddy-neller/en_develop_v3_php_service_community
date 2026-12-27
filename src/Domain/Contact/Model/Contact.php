<?php

declare(strict_types=1);

namespace App\Domain\Contact\Model;

use App\Domain\Contact\Event\ContactAcceptedEvent;
use App\Domain\Contact\Event\ContactDeletedEvent;
use App\Domain\Contact\Event\ContactIgnoredEvent;
use App\Domain\Contact\Event\ContactRequestedEvent;
use App\Domain\Contact\Exception\ContactAlreadyAnsweredException;
use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Exception\ContactAnswerDeniedException;
use App\Domain\Contact\Exception\ContactLimitReachedException;
use App\Domain\Contact\Exception\ContactNotFoundException;
use App\Domain\Contact\Exception\ContactRemovalDeniedException;
use App\Domain\Contact\Exception\ContactWithSelfException;
use App\Domain\Contact\Exception\InvalidContactAnswerException;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use App\Domain\SharedKernel\Event\DomainEventTrait;
use DateTimeImmutable;

/**
 * Lien entre deux membres : d'abord une demande, de son auteur (`requester`) à son destinataire
 * (`recipient`), puis, s'il l'accepte, un contact des deux côtés.
 *
 * L'API en_develop_v2 écrivait une seconde ligne, inversée, à l'acceptation, et devait la retrouver
 * pour rompre le contact. Ici, une seule demande entre deux membres, quel qu'en soit le sens : c'est
 * elle qui devient le contact.
 */
final class Contact
{
    use DomainEventTrait;

    /**
     * Demandes en attente, envoyées ou reçues, et contacts acceptés, au plus, par membre : la limite
     * de l'API en_develop_v2. Une demande ignorée ne compte pas.
     *
     * Rien n'empêche d'en recevoir davantage : l'acceptation vérifie donc à son tour que ni l'un ni
     * l'autre n'a déjà ce nombre de contacts acceptés.
     */
    public const int MAX_ACTIVE_CONTACTS = 50;

    private function __construct(
        private readonly ContactId $id,
        private readonly MemberId $requesterId,
        private readonly MemberId $recipientId,
        private ContactStatus $status,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Le cas d'usage a lu, sous verrou, la demande qui lie déjà ces deux membres et le nombre de
     * contacts actifs de l'auteur ; la règle se décide ici.
     *
     * @param self|null $existing                la demande entre ces deux membres, dans un sens ou dans l'autre
     * @param int       $requesterActiveContacts demandes en attente et contacts acceptés de l'auteur
     *
     * @throws ContactWithSelfException
     * @throws ContactAlreadyExistsException
     * @throws ContactLimitReachedException
     */
    public static function request(
        ContactId $id,
        MemberId $requesterId,
        MemberId $recipientId,
        ?self $existing,
        int $requesterActiveContacts,
        DateTimeImmutable $now,
    ): self {
        if ($requesterId->equals($recipientId)) {
            throw ContactWithSelfException::create();
        }

        if ($existing instanceof self) {
            self::refuseSecondRequest($existing, $requesterId);
        }

        if ($requesterActiveContacts >= self::MAX_ACTIVE_CONTACTS) {
            throw ContactLimitReachedException::forLimit(self::MAX_ACTIVE_CONTACTS);
        }

        $contact = new self(
            id: $id,
            requesterId: $requesterId,
            recipientId: $recipientId,
            status: ContactStatus::Asked,
            createdAt: $now,
            updatedAt: $now,
        );

        $contact->recordEvent(new ContactRequestedEvent($id, $now));

        return $contact;
    }

    public static function reconstitute(
        ContactId $id,
        MemberId $requesterId,
        MemberId $recipientId,
        ContactStatus $status,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
    ): self {
        return new self(
            id: $id,
            requesterId: $requesterId,
            recipientId: $recipientId,
            status: $status,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
        );
    }

    /**
     * Seul le destinataire répond. Une demande ignorée peut encore être acceptée ; une demande
     * acceptée ne change plus : le contact se rompt.
     *
     * Le cas d'usage a compté, sous verrou, les contacts acceptés des deux membres ; la règle se
     * décide ici.
     *
     * @param int $recipientAcceptedContacts contacts acceptés du destinataire
     * @param int $requesterAcceptedContacts contacts acceptés de l'auteur
     *
     * @throws ContactNotFoundException        à qui n'est pas de la demande
     * @throws ContactAnswerDeniedException    à son auteur
     * @throws InvalidContactAnswerException   si la réponse est `asked`
     * @throws ContactAlreadyAnsweredException
     * @throws ContactLimitReachedException    si l'un des deux n'a plus de place pour un contact
     */
    public function answer(
        MemberId $member,
        ContactStatus $answer,
        int $recipientAcceptedContacts,
        int $requesterAcceptedContacts,
        DateTimeImmutable $now,
    ): void {
        $this->assertVisibleTo($member);

        if (!$this->recipientId->equals($member)) {
            throw ContactAnswerDeniedException::create();
        }

        if (!$answer->isAnswer()) {
            throw InvalidContactAnswerException::create();
        }

        if (!$this->status->canBecome($answer)) {
            throw ContactAlreadyAnsweredException::create();
        }

        if (ContactStatus::Accepted === $answer) {
            $this->assertRoomForAContact($recipientAcceptedContacts, $requesterAcceptedContacts);
        }

        $this->status = $answer;
        $this->touch($now);
        $this->recordEvent(
            ContactStatus::Accepted === $answer
                ? new ContactAcceptedEvent($this->id, $now)
                : new ContactIgnoredEvent($this->id, $now),
        );
    }

    /**
     * Une demande n'existe que pour ses deux membres.
     *
     * @throws ContactNotFoundException
     */
    public function assertVisibleTo(MemberId $member): void
    {
        if (!$this->involves($member)) {
            throw new ContactNotFoundException();
        }
    }

    /**
     * Son auteur retire la demande, quel qu'en soit l'état ; un contact accepté se rompt aussi du
     * côté du destinataire. Une demande en attente ou ignorée ne se retire pas de ce côté-là : c'est
     * ce qui empêche son auteur de la renouveler.
     *
     * @throws ContactNotFoundException      à qui n'est pas de la demande
     * @throws ContactRemovalDeniedException
     */
    public function assertRemovableBy(MemberId $member): void
    {
        $this->assertVisibleTo($member);

        if ($this->requesterId->equals($member) || ContactStatus::Accepted === $this->status) {
            return;
        }

        throw ContactRemovalDeniedException::create();
    }

    /**
     * Retirée par un de ses membres (`assertRemovableBy()`), ou parce que le compte de l'un d'eux a
     * été supprimé chez `service_identity` : un contact n'a pas de sens sans ses deux membres.
     */
    public function delete(DateTimeImmutable $now): void
    {
        $this->recordEvent(new ContactDeletedEvent($this->id, $now));
    }

    public function involves(MemberId $member): bool
    {
        return $this->requesterId->equals($member) || $this->recipientId->equals($member);
    }

    public function getId(): ContactId
    {
        return $this->id;
    }

    public function getRequesterId(): MemberId
    {
        return $this->requesterId;
    }

    public function getRecipientId(): MemberId
    {
        return $this->recipientId;
    }

    public function getStatus(): ContactStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * `$existing` lie déjà les deux membres : `$requester` ne peut pas en envoyer une autre.
     *
     * @throws ContactAlreadyExistsException
     */
    private static function refuseSecondRequest(self $existing, MemberId $requester): never
    {
        if (ContactStatus::Accepted === $existing->status) {
            throw ContactAlreadyExistsException::alreadyContacts();
        }

        if ($existing->requesterId->equals($requester)) {
            throw ContactAlreadyExistsException::alreadyRequested();
        }

        throw ContactAlreadyExistsException::requestPending();
    }

    /**
     * @throws ContactLimitReachedException
     */
    private function assertRoomForAContact(int $recipientAcceptedContacts, int $requesterAcceptedContacts): void
    {
        if ($recipientAcceptedContacts >= self::MAX_ACTIVE_CONTACTS) {
            throw ContactLimitReachedException::forRecipient(self::MAX_ACTIVE_CONTACTS);
        }

        if ($requesterAcceptedContacts >= self::MAX_ACTIVE_CONTACTS) {
            throw ContactLimitReachedException::forRequester(self::MAX_ACTIVE_CONTACTS);
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
