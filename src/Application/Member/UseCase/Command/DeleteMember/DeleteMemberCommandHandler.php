<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\DeleteMember;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Member\Port\MemberUserbarStorageInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\UserAccountId;

/**
 * Réaction à la suppression d'un compte, déclenchée par un message du bus.
 *
 * Reçue avant la création, elle pose une **pierre tombale** (`Member::tombstone()`) que le
 * provisionnement tardif trouvera et respectera. Rejouée, elle ne change rien.
 */
final readonly class DeleteMemberCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private MemberUserbarStorageInterface $userbarStorage,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(DeleteMemberCommand $command): void
    {
        $userAccountId = UserAccountId::fromString($command->userAccountId);

        $forgottenUserbar = $this->transactional->transactional(function () use ($userAccountId): ?string {
            $now = $this->clock->now();
            $member = $this->repository->findByUserAccountIdForUpdate($userAccountId);
            $userbarName = $member?->getUserbarName();

            if (!$member instanceof Member) {
                $member = Member::tombstone($userAccountId, $now);
                $this->repository->add($member);
            } else {
                $member->delete($now);
                $this->repository->save($member);
            }

            $this->eventBus->publishAll($member->releaseEvents());

            return $userbarName;
        });

        // Après le commit, comme tout retrait de fichier : une transaction annulée garde sa userbar.
        if (null !== $forgottenUserbar) {
            $this->userbarStorage->remove($forgottenUserbar);
        }
    }
}
