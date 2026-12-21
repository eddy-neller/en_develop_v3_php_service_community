<?php

declare(strict_types=1);

namespace App\Presentation\Mailbox\Presenter;

use App\Application\Mailbox\ReadModel\MailboxMember;
use App\Application\Mailbox\ReadModel\MessageCount;
use App\Application\Mailbox\ReadModel\ModerationResult;
use App\Application\Mailbox\ReadModel\ReceivedMessageItem;
use App\Application\Mailbox\ReadModel\SentMessageItem;
use App\Presentation\Mailbox\ApiResource\MailboxCountResource;
use App\Presentation\Mailbox\ApiResource\MailboxModerationResource;
use App\Presentation\Mailbox\ApiResource\MailboxReceivedMessageResource;
use App\Presentation\Mailbox\ApiResource\MailboxSentMessageResource;

final readonly class MailboxResourcePresenter
{
    public function toReceivedResource(ReceivedMessageItem $item): MailboxReceivedMessageResource
    {
        $resource = new MailboxReceivedMessageResource();
        $resource->id = $item->id;
        $resource->state = $item->state;
        $resource->subject = $item->subject;
        $resource->body = $item->body;
        $resource->sender = $item->sender instanceof MailboxMember ? $this->member($item->sender) : null;
        $resource->createdAt = $item->createdAt;
        $resource->updatedAt = $item->updatedAt;

        return $resource;
    }

    public function toSentResource(SentMessageItem $item): MailboxSentMessageResource
    {
        $resource = new MailboxSentMessageResource();
        $resource->id = $item->id;
        $resource->subject = $item->subject;
        $resource->body = $item->body;
        $resource->recipients = array_map($this->member(...), $item->recipients);
        $resource->createdAt = $item->createdAt;

        return $resource;
    }

    public function toCountResource(MessageCount $count): MailboxCountResource
    {
        $resource = new MailboxCountResource();
        $resource->count = $count->count;

        return $resource;
    }

    public function toModerationResource(ModerationResult $result): MailboxModerationResource
    {
        $resource = new MailboxModerationResource();
        $resource->count = $result->count;
        $resource->processedIds = $result->processedIds;

        return $resource;
    }

    /**
     * @return array{userAccountId: string, username: string|null}
     */
    private function member(MailboxMember $member): array
    {
        return ['userAccountId' => $member->userAccountId, 'username' => $member->username];
    }
}
