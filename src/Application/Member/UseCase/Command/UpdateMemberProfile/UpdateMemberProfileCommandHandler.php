<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\UpdateMemberProfile;

use App\Application\Member\Port\MemberForumPostCountReaderInterface;
use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;

/**
 * Le même cas d'usage sert au membre (`/members/me`) et à l'administrateur (`/members/{id}`) :
 * seule la Presentation décide de qui est visé. Aucun mot de passe demandé, contrairement à
 * l'ancienne API : il appartient à identity, que ce service ne peut pas interroger.
 */
final readonly class UpdateMemberProfileCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
        private MemberForumPostCountReaderInterface $forumPostCounts,
    ) {
    }

    public function handle(UpdateMemberProfileCommand $command): MemberItem
    {
        $userAccountId = UserAccountId::fromString($command->userAccountId);

        return $this->transactional->transactional(function () use ($userAccountId, $command): MemberItem {
            $member = $this->repository->findByUserAccountId($userAccountId);

            if (!$member instanceof Member || $member->isDeleted()) {
                throw new MemberNotFoundException();
            }

            $member->updateProfile($member->getProfile()->with([
                'city' => $command->city,
                'hobbies' => $command->hobbies,
                'job' => $command->job,
                'quote' => $command->quote,
                'signature' => $command->signature,
                'website' => $command->website,
            ]), $this->clock->now());

            $this->repository->save($member);
            $this->eventBus->publishAll($member->releaseEvents());

            $forumPostCount = $this->forumPostCounts->countByMembers([$userAccountId])[$userAccountId->toString()] ?? 0;

            return MemberItem::fromMember($member, $forumPostCount);
        });
    }
}
