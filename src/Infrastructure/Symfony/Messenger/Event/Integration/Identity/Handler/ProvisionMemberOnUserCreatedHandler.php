<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Handler;

use App\Application\Member\UseCase\Command\ProvisionMember\ProvisionMemberCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Infrastructure\Symfony\Messenger\Event\Inbox\ProcessedEventLedgerInterface;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserAccountCreatedIntegrationEvent;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserCreatedByAdminIntegrationEvent;
use App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message\UserRegisteredIntegrationEvent;
use DateTimeInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Provisionne le membre du compte qui vient de naître dans `service_identity`.
 *
 * Deux types du contrat, une seule réaction : qu'un visiteur s'inscrive ou qu'un administrateur crée
 * le compte, ce service a besoin du même membre. Les deux méthodes partagent la clé de
 * déduplication `(eventId, self::class)` — sans collision, chaque événement portant son `eventId`.
 *
 * ## Tout ce que ce handler fait, et surtout ce qu'il ne fait pas
 *
 * Il **traduit** un fait de l'émetteur en commande de ce service : pas de décision métier, pas de
 * lecture, pas de transaction. Le cas d'usage est écrit pour être **commutatif et idempotent**.
 *
 * > **Ne pas ouvrir de `transactional()` autour du dispatch.** Le cas d'usage ouvre et valide la
 * > sienne ; une transaction englobante verrait son `flush()` commiter d'abord, et l'atomicité
 * > serait perdue **sans qu'aucune erreur n'apparaisse**.
 *
 * L'inbox est donc marquée **après** l'effet, hors de sa transaction, déjà validée : c'est le second
 * usage décrit par `ProcessedEventLedgerInterface`. Une panne entre le commit et le marquage fait
 * rejouer la commande, que sa convergence rend inoffensive. L'ordre inverse échangerait ce doublon
 * contre une perte définitive.
 *
 * > **Pas de `sign: true` ici**, contrairement à `LogDomainEventHandler`. La signature est un HMAC de
 * > `kernel.secret` : l'exiger sur un type publié par `service_identity`, qui n'a pas notre
 * > `APP_SECRET`, ferait refuser **tous** les messages — et un message refusé à la lecture est
 * > supprimé de la file.
 */
final readonly class ProvisionMemberOnUserCreatedHandler
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private ProcessedEventLedgerInterface $ledger,
    ) {
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onUserRegistered(UserRegisteredIntegrationEvent $event): void
    {
        $this->provision($event);
    }

    #[AsMessageHandler(bus: 'event.bus')]
    public function onUserCreatedByAdmin(UserCreatedByAdminIntegrationEvent $event): void
    {
        $this->provision($event);
    }

    private function provision(UserAccountCreatedIntegrationEvent $event): void
    {
        if ($this->ledger->hasProcessed($event->eventId, self::class)) {
            return;
        }

        $this->commandBus->dispatch(new ProvisionMemberCommand(
            $event->userAccountId,
            $event->username,
            $event->occurredAt->format(DateTimeInterface::ATOM),
        ));

        $this->ledger->markProcessed($event->eventId, self::class);
    }
}
