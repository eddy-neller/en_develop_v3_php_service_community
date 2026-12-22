<?php

declare(strict_types=1);

namespace App\Application\ContactForm\Port;

use App\Domain\ContactForm\ValueObject\ContactFormMessageId;

/**
 * Identité d'un message du formulaire de contact.
 *
 * Tient le rôle du `nextIdentity()` d'un repository, que ce module n'a pas : le message n'est pas
 * conservé, seul son événement l'est. L'identifiant sert à corréler les journaux d'un même message,
 * de l'outbox jusqu'au futur service Notification.
 */
interface ContactFormMessageIdGeneratorInterface
{
    public function nextIdentity(): ContactFormMessageId;
}
