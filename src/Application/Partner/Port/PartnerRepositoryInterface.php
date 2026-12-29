<?php

declare(strict_types=1);

namespace App\Application\Partner\Port;

use App\Domain\Partner\Model\Partner;
use App\Domain\Partner\ValueObject\PartnerId;
use App\Domain\Partner\ValueObject\PartnerOwnerId;
use App\Domain\Partner\ValueObject\PartnerTitle;
use App\Domain\SharedKernel\ValueObject\Slug;

interface PartnerRepositoryInterface
{
    public function nextIdentity(): PartnerId;

    /**
     * Les partenaires que ce lecteur peut voir : les publiés, les siens, ou tous. Même règle que
     * `Partner::isVisibleTo()`, traduite en requête pour que la pagination porte dessus.
     *
     * @param PartnerOwnerId|null         $viewer            `null` : visiteur anonyme
     * @param bool                        $canSeeUnpublished vrai pour un administrateur : il voit tout
     * @param bool|null                   $published         filtre appliqué à ce que le lecteur voit ; `null` : publiés ou non
     * @param string|null                 $search            texte à trouver dans le titre, la description, l'url ou, pour un administrateur, le pseudo du propriétaire, sans casse ni accents obligatoires
     * @param array<string, 'ASC'|'DESC'> $orderBy           champs de `DisplayListPartnerQuery::SORT_FIELDS`
     *
     * @return array{items: list<Partner>, totalItems: int, totalPages: int}
     */
    public function list(
        ?PartnerOwnerId $viewer,
        bool $canSeeUnpublished,
        ?bool $published,
        ?string $search,
        array $orderBy,
        int $page,
        int $itemsPerPage,
    ): array;

    public function add(Partner $partner): void;

    public function save(Partner $partner): void;

    public function delete(Partner $partner): void;

    public function findById(PartnerId $id): ?Partner;

    /**
     * Relit en verrouillant la ligne jusqu'à la fin de la transaction. À employer dès que le fichier
     * change ou disparaît : deux envois simultanés remplaceraient sinon le même, et l'un des deux
     * nouveaux resterait stocké sans que rien ne l'efface.
     */
    public function findByIdForUpdate(PartnerId $id): ?Partner;

    /**
     * Tous les partenaires de ce propriétaire, publiés ou non.
     *
     * @return list<Partner>
     */
    public function findByOwner(PartnerOwnerId $ownerId): array;

    /**
     * Un autre partenaire (que `$except`) porte-t-il déjà ce titre ou ce slug ?
     */
    public function isTitleOrSlugTaken(PartnerTitle $title, Slug $slug, ?PartnerId $except = null): bool;

    /**
     * Ajoute un clic à un partenaire **publié**, en une seule requête atomique.
     *
     * @return bool `false` si aucun partenaire publié ne porte cet identifiant
     */
    public function incrementClickCount(PartnerId $id): bool;
}
