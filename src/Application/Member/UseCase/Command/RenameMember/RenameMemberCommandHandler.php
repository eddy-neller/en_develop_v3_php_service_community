<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\RenameMember;

use App\Application\Member\Port\MemberRepositoryInterface;
use App\Application\Shared\CQRS\Command\CommandHandlerInterface;
use App\Application\Shared\Port\ClockInterface;
use App\Application\Shared\Port\DomainEventBusInterface;
use App\Application\Shared\Port\TransactionalInterface;
use App\Domain\Member\Model\Member;
use App\Domain\Member\ValueObject\MemberUsername;
use App\Domain\Member\ValueObject\UserAccountId;
use DateTimeImmutable;

/**
 * Réaction au renommage d'un compte, déclenchée par un message du bus.
 *
 * Un renommage peut arriver **avant** la création du compte : SQS ne garantit pas l'ordre. Le
 * compte existe forcément chez l'émetteur, puisqu'il a été renommé : le membre est donc provisionné
 * ici, avec ce pseudo. La création reçue ensuite trouvera un pseudo plus récent que le sien et
 * n'y touchera pas.
 */
final readonly class RenameMemberCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(RenameMemberCommand $command): void
    {
        $userAccountId = UserAccountId::fromString($command->userAccountId);
        $username = MemberUsername::fromString($command->username);
        $asOf = new DateTimeImmutable($command->occurredAt);

        $this->transactional->transactional(function () use ($userAccountId, $username, $asOf): void {
            $now = $this->clock->now();
            $member = $this->repository->findByUserAccountId($userAccountId);

            if (!$member instanceof Member) {
                $member = Member::provision($userAccountId, $username, $asOf, $now);
                $this->repository->add($member);
            } else {
                $member->learnUsername($username, $asOf, $now);
                $this->repository->save($member);
            }

            $this->eventBus->publishAll($member->releaseEvents());
        });
    }
}
