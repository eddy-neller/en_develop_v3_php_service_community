<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message;

use DateTimeImmutable;

/**
 * Naissance d'un compte chez `service_identity`, quel qu'en soit l'auteur.
 *
 * `username` est **facultatif** dans le contrat : un émetteur qui ne le publie pas encore reste
 * lisible, et le membre est alors provisionné sans pseudo. C'est cette tolérance qui permet à ce
 * service de se livrer **avant** l'émetteur (`docs/integration_events.md`, « Le pseudo »).
 */
abstract readonly class UserAccountCreatedIntegrationEvent extends UserIntegrationEvent
{
    public function __construct(
        string $eventId,
        string $userAccountId,
        DateTimeImmutable $occurredAt,
        public ?string $username = null,
    ) {
        parent::__construct($eventId, $userAccountId, $occurredAt);
    }
}
