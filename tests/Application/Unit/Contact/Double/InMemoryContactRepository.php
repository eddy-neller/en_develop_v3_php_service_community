<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\Double;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use App\Tests\Application\Unit\Contact\ContactIds;

/**
 * Repository en mémoire, rangé par identifiant. Il note les verrous demandés, les relectures sous
 * verrou et les lectures qui décident, dans l'ordre (`$calls`), pour vérifier qu'un cas d'usage prend
 * les verrous, et les prend avant de lire.
 */
final class InMemoryContactRepository implements ContactRepositoryInterface
{
    /** @var array<string, Contact> */
    public array $contacts = [];

    /** @var list<string> */
    public array $calls = [];

    /** @var list<list<string>> */
    public array $lockedMembers = [];

    /** @var list<string> */
    public array $readForUpdate = [];

    /** @var array{member: string, statuses: list<ContactStatus>, page: int, itemsPerPage: int}|null */
    public ?array $lastListing = null;

    public function nextIdentity(): ContactId
    {
        return ContactId::fromString(ContactIds::NEXT);
    }

    public function lockMembers(MemberId $first, MemberId $second): void
    {
        $this->calls[] = 'lockMembers';
        $this->lockedMembers[] = [$first->toString(), $second->toString()];
    }

    public function findById(ContactId $id): ?Contact
    {
        return $this->contacts[$id->toString()] ?? null;
    }

    public function findByIdForUpdate(ContactId $id): ?Contact
    {
        $this->calls[] = 'findByIdForUpdate';
        $this->readForUpdate[] = $id->toString();

        return $this->findById($id);
    }

    public function findBetween(MemberId $first, MemberId $second): ?Contact
    {
        $this->calls[] = 'findBetween';

        foreach ($this->contacts as $contact) {
            if ($contact->involves($first) && $contact->involves($second)) {
                return $contact;
            }
        }

        return null;
    }

    public function countUnacceptedSentBy(MemberId $member): int
    {
        $this->calls[] = 'countUnacceptedSentBy';

        return count(array_filter(
            $this->contacts,
            static fn (Contact $contact): bool => $contact->getRequesterId()->equals($member) && ContactStatus::Accepted !== $contact->getStatus(),
        ));
    }

    public function countAcceptedOf(MemberId $member): int
    {
        $this->calls[] = 'countAcceptedOf';

        return count(array_filter(
            $this->contacts,
            static fn (Contact $contact): bool => $contact->involves($member) && ContactStatus::Accepted === $contact->getStatus(),
        ));
    }

    public function countPendingReceivedBy(MemberId $member): int
    {
        return count(array_filter(
            $this->contacts,
            static fn (Contact $contact): bool => $contact->getRecipientId()->equals($member) && ContactStatus::Asked === $contact->getStatus(),
        ));
    }

    public function listAcceptedOf(MemberId $member, int $page, int $itemsPerPage): array
    {
        return $this->page(
            static fn (Contact $contact): bool => $contact->involves($member) && ContactStatus::Accepted === $contact->getStatus(),
            $member,
            [],
            $page,
            $itemsPerPage,
        );
    }

    public function listReceivedBy(MemberId $member, array $statuses, int $page, int $itemsPerPage): array
    {
        return $this->page(
            static fn (Contact $contact): bool => $contact->getRecipientId()->equals($member) && self::hasStatus($contact, $statuses),
            $member,
            $statuses,
            $page,
            $itemsPerPage,
        );
    }

    public function listSentBy(MemberId $member, array $statuses, int $page, int $itemsPerPage): array
    {
        return $this->page(
            static fn (Contact $contact): bool => $contact->getRequesterId()->equals($member) && self::hasStatus($contact, $statuses),
            $member,
            $statuses,
            $page,
            $itemsPerPage,
        );
    }

    public function findInvolving(MemberId $member): array
    {
        return array_values(array_filter($this->contacts, static fn (Contact $contact): bool => $contact->involves($member)));
    }

    public function add(Contact $contact): void
    {
        $this->contacts[$contact->getId()->toString()] = $contact;
    }

    public function save(Contact $contact): void
    {
        $this->contacts[$contact->getId()->toString()] = $contact;
    }

    public function delete(Contact $contact): void
    {
        unset($this->contacts[$contact->getId()->toString()]);
    }

    /**
     * @param list<ContactStatus> $statuses
     */
    private static function hasStatus(Contact $contact, array $statuses): bool
    {
        return [] === $statuses || in_array($contact->getStatus(), $statuses, true);
    }

    /**
     * Toutes les lignes retenues tiennent sur la page : les tests n'éprouvent pas ici la pagination,
     * que le repository Doctrine fait, mais ce que le cas d'usage lui demande.
     *
     * @param callable(Contact): bool $filter
     * @param list<ContactStatus>     $statuses
     *
     * @return array{items: list<Contact>, totalItems: int, totalPages: int}
     */
    private function page(callable $filter, MemberId $member, array $statuses, int $page, int $itemsPerPage): array
    {
        $this->lastListing = ['member' => $member->toString(), 'statuses' => $statuses, 'page' => $page, 'itemsPerPage' => $itemsPerPage];
        $items = array_values(array_filter($this->contacts, $filter));

        return ['items' => $items, 'totalItems' => count($items), 'totalPages' => 1];
    }
}
