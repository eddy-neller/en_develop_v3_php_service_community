<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\ReplaceMemberUserbar;

use App\Application\Member\Port\MemberForumPostCountReaderInterface;
use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\Port\MemberUserbarStorageInterface;
use App\Application\Member\Port\MemberUserbarValidatorInterface;
use App\Application\Member\ReadModel\MemberItem;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Exception\MemberNotFoundException;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;
use Exception;

/**
 * Même ordre que la capture d'un site (`ReplaceSiteImageCommandHandler`) : le fichier est rangé
 * **avant** la transaction, retiré si elle échoue ; l'ancien n'est retiré qu'après le commit. Un
 * échec laisse au pire un objet orphelin dans le bucket, jamais un membre pointant vers un objet
 * absent.
 */
final readonly class ReplaceMemberUserbarCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private MemberUserbarValidatorInterface $userbarValidator,
        private MemberUserbarStorageInterface $userbarStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
        private MemberForumPostCountReaderInterface $forumPostCounts,
    ) {
    }

    public function handle(ReplaceMemberUserbarCommand $command): MemberItem
    {
        $userAccountId = UserAccountId::fromString($command->userAccountId);
        $this->userbarValidator->validate($command->userbarFile);

        $userbarName = $this->userbarStorage->store($command->userbarFile);

        try {
            $replacement = $this->transactional->transactional(function () use ($userAccountId, $userbarName): array {
                $member = $this->repository->findByUserAccountIdForUpdate($userAccountId);

                if (!$member instanceof Member || $member->isDeleted()) {
                    throw new MemberNotFoundException();
                }

                $previousUserbarName = $member->getUserbarName();
                $member->replaceUserbar($userbarName, $this->clock->now());

                $this->repository->save($member);
                $this->eventBus->publishAll($member->releaseEvents());

                return ['previousUserbarName' => $previousUserbarName, 'member' => $member];
            });
        } catch (Exception $exception) {
            $this->userbarStorage->remove($userbarName);

            throw $exception;
        }

        if (null !== $replacement['previousUserbarName']) {
            $this->userbarStorage->remove($replacement['previousUserbarName']);
        }

        $forumPostCount = $this->forumPostCounts->countByMembers([$userAccountId])[$userAccountId->toString()] ?? 0;

        return MemberItem::fromMember($replacement['member'], $forumPostCount);
    }
}
