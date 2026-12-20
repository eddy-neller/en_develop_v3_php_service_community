<?php

declare(strict_types=1);

namespace App\Presentation\Contact\Presenter;

use App\Application\Contact\ReadModel\ContactCount;
use App\Application\Contact\ReadModel\ContactItem;
use App\Application\Contact\ReadModel\ContactMember;
use App\Presentation\Contact\ApiResource\ContactCountResource;
use App\Presentation\Contact\ApiResource\ContactResource;

final readonly class ContactResourcePresenter
{
    public function toResource(ContactItem $contact): ContactResource
    {
        $resource = new ContactResource();

        $resource->id = $contact->id;
        $resource->state = $contact->status;
        $resource->requester = $this->member($contact->requesterId, $contact->requester);
        $resource->recipient = $this->member($contact->recipientId, $contact->recipient);
        $resource->createdAt = $contact->createdAt;
        $resource->updatedAt = $contact->updatedAt;

        return $resource;
    }

    public function toCountResource(ContactCount $count): ContactCountResource
    {
        $resource = new ContactCountResource();
        $resource->count = $count->count;

        return $resource;
    }

    /**
     * @return array{userAccountId: string, username: string|null}
     */
    private function member(string $userAccountId, ?ContactMember $member): array
    {
        return ['userAccountId' => $userAccountId, 'username' => $member?->username];
    }
}
