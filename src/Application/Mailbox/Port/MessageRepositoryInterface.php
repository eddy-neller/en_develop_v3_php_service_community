<?php

declare(strict_types=1);

namespace App\Application\Mailbox\Port;

use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageId;

/**
 * Les messages tels que leurs auteurs les ont envoyés. Les listes vont du plus récent au plus ancien,
 * comme dans l'API en_develop_v2.
 */
interface MessageRepositoryInterface
{
    public function nextIdentity(): MessageId;

    public function findById(MessageId $id): ?Message;

    /**
     * Le contenu d'une page de copies reçues : un appel par page, jamais un par ligne.
     *
     * @param list<MessageId> $ids
     *
     * @return array<string, Message> indexé par identifiant ; un message absent n'y est pas
     */
    public function findByIds(array $ids): array;

    /**
     * @return array{items: list<Message>, totalItems: int, totalPages: int}
     */
    public function listSentBy(MemberId $sender, int $page, int $itemsPerPage): array;

    public function add(Message $message): void;

    /**
     * Le compte de l'auteur a été supprimé : ses messages dont plus aucune copie n'existe partent,
     * les autres restent dans les boîtes de leurs destinataires, sans auteur.
     */
    public function forgetSender(MemberId $sender): void;

    /**
     * Supprime le message s'il n'a plus ni auteur ni copie : plus personne ne peut le lire.
     */
    public function deleteIfOrphan(MessageId $id): void;
}
