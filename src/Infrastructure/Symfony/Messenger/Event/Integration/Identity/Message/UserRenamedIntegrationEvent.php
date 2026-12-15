<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Integration\Identity\Message;

use DateTimeImmutable;

/**
 * `identity.user.renamed` — Le pseudo du compte a changé chez l'émetteur.
 *
 * `username` y est **obligatoire** : un renommage sans pseudo ne dit rien, et le recevoir est une
 * violation du contrat, conservée dans `failed_user_events`.
 *
 * `occurredAt` porte une décision : SQS ne garantit pas l'ordre, et deux renommages rapprochés
 * peuvent arriver inversés. Le cas d'usage garde le pseudo du fait **le plus récent**, pas du
 * dernier reçu.
 */
final readonly class UserRenamedIntegrationEvent extends UserIntegrationEvent
{
    public function __construct(
        string $eventId,
        string $userAccountId,
        DateTimeImmutable $occurredAt,
        public string $username,
    ) {
        parent::__construct($eventId, $userAccountId, $occurredAt);
    }
}
