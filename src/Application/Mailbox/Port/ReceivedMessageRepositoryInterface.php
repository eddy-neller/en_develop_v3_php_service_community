<?php

declare(strict_types=1);

namespace App\Application\Mailbox\Port;

use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;

/**
 * Les copies reçues, dans les boîtes de leurs destinataires. Les listes vont de la plus récente à la
 * plus ancienne, comme dans l'API en_develop_v2.
 */
interface ReceivedMessageRepositoryInterface
{
    public function nextIdentity(): ReceivedMessageId;

    /**
     * Sérialise, jusqu'à la fin de la transaction en cours, tout envoi vers l'une de ces boîtes : deux
     * messages simultanés ne la font pas déborder de ses plafonds. À appeler en tête de transaction,
     * avant de compter.
     *
     * @param list<MemberId> $recipients
     */
    public function lockMailboxes(array $recipients): void;

    /**
     * Les copies d'une boîte, dans l'un de ces états ; aucun pour tous.
     *
     * @param list<ReceivedMessageState> $states
     */
    public function countIn(MemberId $recipient, array $states = []): int;

    public function findById(ReceivedMessageId $id): ?ReceivedMessage;

    /**
     * Relit la copie en verrouillant sa ligne jusqu'à la fin de la transaction : deux changements
     * d'état simultanés se suivent au lieu de s'écraser.
     */
    public function findByIdForUpdate(ReceivedMessageId $id): ?ReceivedMessage;

    /**
     * La même chose pour un lot, lignes verrouillées dans l'ordre des identifiants : deux lots qui se
     * recouvrent s'attendent au lieu de s'interbloquer.
     *
     * @param list<ReceivedMessageId> $ids
     *
     * @return array<string, ReceivedMessage> indexé par identifiant ; une copie absente n'y est pas
     */
    public function findByIdsForUpdate(array $ids): array;

    /**
     * @param list<ReceivedMessageState> $states les copies dans l'un de ces états ; aucun pour toutes
     *
     * @return array{items: list<ReceivedMessage>, totalItems: int, totalPages: int}
     */
    public function listIn(MemberId $recipient, array $states, int $page, int $itemsPerPage): array;

    /**
     * Toute la boîte d'un membre, pour la vider quand son compte est supprimé.
     *
     * @return list<ReceivedMessage>
     */
    public function findAllIn(MemberId $recipient): array;

    public function add(ReceivedMessage $received): void;

    public function save(ReceivedMessage $received): void;

    public function delete(ReceivedMessage $received): void;
}
