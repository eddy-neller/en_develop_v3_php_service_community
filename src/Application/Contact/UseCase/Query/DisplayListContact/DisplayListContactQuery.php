<?php

declare(strict_types=1);

namespace App\Application\Contact\UseCase\Query\DisplayListContact;

use App\Application\Shared\CQRS\Query\QueryInterface;

/**
 * Une page du carnet d'un membre, de la demande la plus récente à la plus ancienne. Pas de cache
 * (`DisplayContactQuery`).
 */
final readonly class DisplayListContactQuery implements QueryInterface
{
    /** Ses contacts acceptés, qu'il ait envoyé la demande ou l'ait reçue. */
    public const string BOX_CONTACTS = 'contacts';

    /** Les demandes qu'il a reçues. */
    public const string BOX_RECEIVED = 'received';

    /** Les demandes qu'il a envoyées. */
    public const string BOX_SENT = 'sent';

    /**
     * @param string      $memberId compte du membre (le `sub` du JWT)
     * @param string      $box      `BOX_CONTACTS`, `BOX_RECEIVED` ou `BOX_SENT`
     * @param string|null $state    `asked`, `accepted` ou `ignored` ; ignoré pour `BOX_CONTACTS`
     */
    public function __construct(
        public string $memberId,
        public string $box,
        public ?string $state = null,
        public ?string $page = null,
        public ?string $itemsPerPage = null,
    ) {
    }
}
