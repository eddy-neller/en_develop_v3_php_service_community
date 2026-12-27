<?php

declare(strict_types=1);

namespace App\Application\Contact\Port;

use App\Domain\Contact\Exception\ContactAlreadyExistsException;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;

/**
 * Les listes vont de la plus récente demande à la plus ancienne, comme dans l'API en_develop_v2.
 */
interface ContactRepositoryInterface
{
    public function nextIdentity(): ContactId;

    /**
     * Sérialise, jusqu'à la fin de la transaction en cours, toute écriture qui concerne l'un de ces
     * deux membres : deux demandes croisées ne se créent pas toutes les deux, et deux demandes
     * simultanées d'un même membre, ou deux acceptations, ne dépassent pas sa limite. À appeler avant
     * toute lecture qui décide ; après `findByIdForUpdate()` s'il en faut les membres, jamais l'inverse,
     * pour que deux transactions ne s'attendent pas l'une l'autre.
     */
    public function lockMembers(MemberId $first, MemberId $second): void;

    public function findById(ContactId $id): ?Contact;

    /**
     * Relit la demande en verrouillant sa ligne jusqu'à la fin de la transaction : deux réponses, ou
     * une réponse et un retrait, simultanés se suivent au lieu de s'écraser.
     */
    public function findByIdForUpdate(ContactId $id): ?Contact;

    /**
     * La demande entre ces deux membres, dans un sens ou dans l'autre.
     */
    public function findBetween(MemberId $first, MemberId $second): ?Contact;

    /**
     * Les contacts acceptés du membre, qu'il ait envoyé la demande ou l'ait reçue.
     */
    public function countAcceptedOf(MemberId $member): int;

    /**
     * Les demandes envoyées et pas acceptées, en attente ou ignorées : ce qui compte dans la limite de
     * `Contact::MAX_SENT_REQUESTS`.
     */
    public function countUnacceptedSentBy(MemberId $member): int;

    /**
     * Les demandes reçues qui attendent encore une réponse.
     */
    public function countPendingReceivedBy(MemberId $member): int;

    /**
     * Les contacts acceptés du membre, qu'il ait envoyé la demande ou l'ait reçue, les derniers
     * acceptés d'abord.
     *
     * @return array{items: list<Contact>, totalItems: int, totalPages: int}
     */
    public function listAcceptedOf(MemberId $member, int $page, int $itemsPerPage): array;

    /**
     * @param list<ContactStatus> $statuses les demandes dans l'un de ces états ; aucun pour tous
     *
     * @return array{items: list<Contact>, totalItems: int, totalPages: int}
     */
    public function listReceivedBy(MemberId $member, array $statuses, int $page, int $itemsPerPage): array;

    /**
     * @param list<ContactStatus> $statuses les demandes dans l'un de ces états ; aucun pour tous
     *
     * @return array{items: list<Contact>, totalItems: int, totalPages: int}
     */
    public function listSentBy(MemberId $member, array $statuses, int $page, int $itemsPerPage): array;

    /**
     * Toutes les demandes du membre, envoyées ou reçues, quel qu'en soit l'état.
     *
     * @return list<Contact>
     */
    public function findInvolving(MemberId $member): array;

    /**
     * @throws ContactAlreadyExistsException si une demande lie déjà ces deux membres
     */
    public function add(Contact $contact): void;

    public function save(Contact $contact): void;

    /**
     * Sans effet sur une demande déjà supprimée.
     */
    public function delete(Contact $contact): void;
}
