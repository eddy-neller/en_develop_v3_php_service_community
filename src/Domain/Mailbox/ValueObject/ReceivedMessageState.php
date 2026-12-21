<?php

declare(strict_types=1);

namespace App\Domain\Mailbox\ValueObject;

/**
 * Où en est une copie reçue, pour son destinataire : tous les états se choisissent librement, dans
 * un sens comme dans l'autre. `deleted` est la corbeille ; la copie ne disparaît qu'à sa suppression.
 */
enum ReceivedMessageState: string
{
    case Unread = 'unread';
    case Read = 'read';
    case Archived = 'archived';
    case Deleted = 'deleted';
}
