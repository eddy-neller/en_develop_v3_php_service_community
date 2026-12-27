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
     * Contacts acceptés au plus par membre, vérifiés à l'envoi pour l'auteur et à l'acceptation pour
     * les deux membres. L'API en_develop_v2 n'avait qu'une limite, 50, demandes en attente comprises.
     */
    public const int MAX_CONTACTS = 200;

    /**
     * Demandes envoyées et pas acceptées, au plus, par membre. Une demande ignorée compte : son auteur
     * la voit toujours en attente, et ne plus la compter lui apprendrait qu'elle a été ignorée. Il
     * libère une place en la retirant. Les demandes reçues ne comptent pas : le membre ne choisit pas
     * d'en recevoir.
     */
    public const int MAX_SENT_REQUESTS = 50;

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
     * Le cas d'usage a lu, sous verrou, la demande qui lie déjà ces deux membres, et compté les
     * contacts et les demandes envoyées de l'auteur ; la règle se décide ici.
     *
     * @param self|null $existing                  la demande entre ces deux membres, dans un sens ou dans l'autre
     * @param int       $requesterAcceptedContacts contacts acceptés de l'auteur
     * @param int       $requesterSentRequests     demandes envoyées par l'auteur, en attente ou ignorées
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
        int $requesterAcceptedContacts,
        int $requesterSentRequests,
        DateTimeImmutable $now,
    ): self {
        self::assertNotWithSelf($requesterId, $recipientId);
        self::assertNoExistingRequest($existing, $requesterId);
        self::assertContactsLeft($requesterAcceptedContacts);
        self::assertSentRequestsLeft($requesterSentRequests);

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
        $this->assertReceivedBy($member);
        $this->assertIsAnAnswer($answer);
        $this->assertCanStillBecome($answer);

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

    /**
     * L'état tel que ce membre peut le connaître : ignorée, une demande reste en attente pour son
     * auteur, qui n'a pas à savoir qu'on l'a ignoré.
     */
    public function statusSeenBy(MemberId $member): ContactStatus
    {
        return $this->isSecretlyIgnoredFor($member) ? ContactStatus::Asked : $this->status;
    }

    /**
     * La date suit l'état (`statusSeenBy()`) : celle de la réponse dirait à l'auteur qu'il y en a une.
     */
    public function updatedAtSeenBy(MemberId $member): DateTimeImmutable
    {
        return $this->isSecretlyIgnoredFor($member) ? $this->createdAt : $this->updatedAt;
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
     * Une demande lie déjà les deux membres : `$requester` ne peut pas en envoyer une autre.
     *
     * @throws ContactAlreadyExistsException
     */
    private static function assertNoExistingRequest(?self $existing, MemberId $requester): void
    {
        if (!$existing instanceof self) {
            return;
        }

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
        if ($recipientAcceptedContacts >= self::MAX_CONTACTS) {
            throw ContactLimitReachedException::forContacts(self::MAX_CONTACTS);
        }

        if ($requesterAcceptedContacts >= self::MAX_CONTACTS) {
            throw ContactLimitReachedException::forRequester(self::MAX_CONTACTS);
        }
    }

    private function isSecretlyIgnoredFor(MemberId $member): bool
    {
        return ContactStatus::Ignored === $this->status && !$this->recipientId->equals($member);
    }

    private static function assertNotWithSelf(MemberId $requesterId, MemberId $recipientId): void
    {
        if ($requesterId->equals($recipientId)) {
            throw ContactWithSelfException::create();
        }
    }

    private static function assertContactsLeft(int $acceptedContacts): void
    {
        if ($acceptedContacts >= self::MAX_CONTACTS) {
            throw ContactLimitReachedException::forContacts(self::MAX_CONTACTS);
        }
    }

    private static function assertSentRequestsLeft(int $sentRequests): void
    {
        if ($sentRequests >= self::MAX_SENT_REQUESTS) {
            throw ContactLimitReachedException::forSentRequests(self::MAX_SENT_REQUESTS);
        }
    }

    private function assertReceivedBy(MemberId $member): void
    {
        if (!$this->recipientId->equals($member)) {
            throw ContactAnswerDeniedException::create();
        }
    }

    private function assertIsAnAnswer(ContactStatus $answer): void
    {
        if (!$answer->isAnswer()) {
            throw InvalidContactAnswerException::create();
        }
    }

    private function assertCanStillBecome(ContactStatus $answer): void
    {
        if (!$this->status->canBecome($answer)) {
            throw ContactAlreadyAnsweredException::create();
        }
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }
}
