<?php

declare(strict_types=1);

namespace App\Presentation\Member\Presenter;

use App\Application\Member\Port\MemberUserbarUrlResolverInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Presentation\Member\ApiResource\MemberResource;

final readonly class MemberResourcePresenter
{
    public function __construct(
        private MemberUserbarUrlResolverInterface $userbarUrlResolver,
    ) {
    }

    public function toResource(MemberItem $member): MemberResource
    {
        $resource = new MemberResource();

        $resource->userAccountId = $member->userAccountId;
        $resource->username = $member->username;
        $resource->city = $member->city;
        $resource->hobbies = $member->hobbies;
        $resource->job = $member->job;
        $resource->quote = $member->quote;
        $resource->signature = $member->signature;
        $resource->website = $member->website;
        $resource->userbarUrl = $this->userbarUrlResolver->resolve($member->userbarName);
        $resource->nbForumPost = $member->forumPostCount;
        $resource->createdAt = $member->createdAt;
        $resource->updatedAt = $member->updatedAt;

        return $resource;
    }
}
