<?php

declare(strict_types=1);

namespace App\Tests\Application\Unit\Contact\UseCase\Query;

use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\UseCase\Query\DisplayContactWithMember\DisplayContactWithMemberQuery;
use App\Application\Contact\UseCase\Query\DisplayContactWithMember\DisplayContactWithMemberQueryHandler;
use App\Tests\Application\Unit\Contact\ContactIds;
use App\Tests\Application\Unit\Contact\ContactTestTrait;
use PHPUnit\Framework\TestCase;

final class DisplayContactWithMemberTest extends TestCase
{
    use ContactTestTrait;

    protected function setUp(): void
    {
        $this->setUpContacts();
    }

    public function testEitherMemberFindsTheRequestThatLinksThem(): void
    {
        $this->storeContact();

        foreach ([[ContactIds::ALICE, ContactIds::BOB], [ContactIds::BOB, ContactIds::ALICE]] as [$viewer, $member]) {
            $item = $this->find($viewer, $member);

            $this->assertSame(ContactIds::CONTACT, $item?->id);
            $this->assertSame('alice', $item->requester?->username);
            $this->assertSame('bob', $item->recipient?->username);
        }
    }

    public function testNothingLinksTheMemberToAStranger(): void
    {
        $this->storeContact();

        $this->assertNotInstanceOf(ContactItem::class, $this->find(ContactIds::CAROL, ContactIds::ALICE));
    }

    private function find(string $viewerId, string $memberId): ?ContactItem
    {
        return new DisplayContactWithMemberQueryHandler($this->contacts, $this->members)
            ->handle(new DisplayContactWithMemberQuery($viewerId, $memberId));
    }
}
