<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Command\ProvisionMember;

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
 * Réaction à la naissance d'un compte, déclenchée par un message du bus.
 *
 * **Idempotent et commutatif** avec le renommage et la suppression : un membre déjà là n'est pas
 * recréé, il apprend seulement le pseudo si celui-ci est plus récent — et une pierre tombale reste
 * une pierre tombale. Ces décisions appartiennent à `Member` ; ce handler ne fait que choisir entre
 * créer et mettre à jour.
 *
 * `findByUserAccountId()` est un check-then-act : deux messages concurrents peuvent le franchir
 * ensemble. La clé primaire départage ; le perdant échoue, Messenger le rejoue, et la relecture
 * trouve le membre créé entre-temps.
 */
final readonly class ProvisionMemberCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private MemberRepositoryInterface $repository,
        private ClockInterface $clock,
        private TransactionalInterface $transactional,
        private DomainEventBusInterface $eventBus,
    ) {
    }

    public function handle(ProvisionMemberCommand $command): void
    {
        $userAccountId = UserAccountId::fromString($command->userAccountId);
        $username = null === $command->username ? null : MemberUsername::fromString($command->username);
        $asOf = new DateTimeImmutable($command->occurredAt);

        $this->transactional->transactional(function () use ($userAccountId, $username, $asOf): void {
            $now = $this->clock->now();
            $member = $this->repository->findByUserAccountId($userAccountId);

            if (!$member instanceof Member) {
                $member = Member::provision($userAccountId, $username, $asOf, $now);
                $this->repository->add($member);
            } elseif ($username instanceof MemberUsername) {
                $member->learnUsername($username, $asOf, $now);
                $this->repository->save($member);
            }

            $this->eventBus->publishAll($member->releaseEvents());
        });
    }
}
