<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Query;

use App\Application\Contact\UseCase\Query\DisplayListContact\DisplayListContactQuery;
use App\Application\Contact\UseCase\Query\DisplayListContact\DisplayListContactQueryHandler;
use App\Domain\Contact\Exception\InvalidContactStatusException;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DisplayListContactTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
        $this->storeContact(ContactIds::ALICE, ContactIds::BOB, ContactStatus::Accepted);
        $this->storeContact(ContactIds::CAROL, ContactIds::ALICE, ContactStatus::Asked, ContactIds::OTHER_CONTACT);
    }

    public function testContactsAreTheAcceptedRequestsWithTheirMembersReadOnce(): void
    {
        $list = $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, DisplayListContactQuery::BOX_CONTACTS, ['ignored'], '2', '5'));

        $this->assertSame([ContactIds::CONTACT], array_column($list->items, 'id'));
        $this->assertSame('bob', $list->items[0]->recipient?->username);
        $this->assertSame(1, $list->totalItems);
        $this->assertSame(1, $list->totalPages);
        $this->assertSame(['member' => ContactIds::ALICE, 'statuses' => [], 'page' => 2, 'itemsPerPage' => 5], $this->contacts->lastListing, "Le filtre d'état ne vaut pas pour les contacts.");
        $this->assertSame([[ContactIds::ALICE, ContactIds::BOB]], $this->members->calls);
    }

    public function testReceivedRequestsCanBeFilteredByState(): void
    {
        $list = $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, DisplayListContactQuery::BOX_RECEIVED, ['asked']));

        $this->assertSame([ContactIds::OTHER_CONTACT], array_column($list->items, 'id'));
        $this->assertNull($list->items[0]->requester, "Carol n'est pas connue ici.");
        $this->assertSame([ContactStatus::Asked], $this->contacts->lastListing['statuses'] ?? null);
    }

    /**
     * @return iterable<string, array{list<string>, list<ContactStatus>}>
     */
    public static function provideSentStates(): iterable
    {
        yield 'pending' => [['asked'], [ContactStatus::Asked, ContactStatus::Ignored]];
        yield 'ignored' => [['ignored'], [ContactStatus::Asked, ContactStatus::Ignored]];
        yield 'both' => [['asked', 'ignored'], [ContactStatus::Asked, ContactStatus::Ignored]];
        yield 'pending and accepted' => [['asked', 'accepted'], [ContactStatus::Asked, ContactStatus::Ignored, ContactStatus::Accepted]];
        yield 'accepted' => [['accepted'], [ContactStatus::Accepted]];
    }

    /**
     * @param list<string>        $states
     * @param list<ContactStatus> $expected
     */
    #[DataProvider('provideSentStates')]
    public function testTheSentFilterDoesNotTellIgnoredRequestsFromPendingOnes(array $states, array $expected): void
    {
        $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, DisplayListContactQuery::BOX_SENT, $states));

        $this->assertSame($expected, $this->contacts->lastListing['statuses'] ?? null);
    }

    public function testAnIgnoredRequestIsListedAsPendingToItsAuthor(): void
    {
        $this->storeContact(ContactIds::ALICE, ContactIds::CAROL, ContactStatus::Ignored, ContactIds::OTHER_CONTACT);

        $list = $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, DisplayListContactQuery::BOX_SENT, ['asked']));

        $this->assertSame([ContactIds::OTHER_CONTACT], array_column($list->items, 'id'), "La demande acceptée n'est plus une demande en cours.");
        $this->assertSame('asked', $list->items[0]->status);
    }

    public function testSentRequestsOfAnyState(): void
    {
        $list = $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, DisplayListContactQuery::BOX_SENT));

        $this->assertSame([ContactIds::CONTACT], array_column($list->items, 'id'));
        $this->assertSame(['member' => ContactIds::ALICE, 'statuses' => [], 'page' => 1, 'itemsPerPage' => 30], $this->contacts->lastListing);
    }

    public function testAnEmptyPageReadsNoMember(): void
    {
        $list = $this->handler()->handle(new DisplayListContactQuery(ContactIds::BOB, DisplayListContactQuery::BOX_RECEIVED, ['ignored']));

        $this->assertSame([], $list->items);
        $this->assertSame([[]], $this->members->calls);
    }

    public function testAnUnknownStateIsRefused(): void
    {
        $this->expectException(InvalidContactStatusException::class);
        $this->expectExceptionMessage('"blocked" is not a contact state: use "asked", "accepted" or "ignored".');

        $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, DisplayListContactQuery::BOX_SENT, ['asked', 'blocked']));
    }

    public function testAnUnknownBoxIsABug(): void
    {
        $this->expectException(LogicException::class);

        $this->handler()->handle(new DisplayListContactQuery(ContactIds::ALICE, 'archived'));
    }

    private function handler(): DisplayListContactQueryHandler
    {
        return new DisplayListContactQueryHandler($this->contacts, $this->members);
    }
}
