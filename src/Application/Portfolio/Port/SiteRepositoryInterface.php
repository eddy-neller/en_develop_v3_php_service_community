<?php

declare(strict_types=1);

namespace App\Application\Portfolio\Port;

use App\Domain\Portfolio\Model\Site;
use App\Domain\Portfolio\ValueObject\SiteId;
use App\Domain\Portfolio\ValueObject\SiteTitle;
use App\Domain\SharedKernel\ValueObject\Slug;

interface SiteRepositoryInterface
{
    public function nextIdentity(): SiteId;

    /**
     * @param bool|null                   $published `null` : publiés ou non
     * @param string|null                 $search    texte à trouver dans le titre, la description, le rôle, la technologie ou l'url, sans casse ni accents obligatoires
     * @param array<string, 'ASC'|'DESC'> $orderBy   champs de `DisplayListSiteQuery::SORT_FIELDS`
     *
     * @return array{items: list<Site>, totalItems: int, totalPages: int}
     */
    public function list(?bool $published, ?string $search, array $orderBy, int $page, int $itemsPerPage): array;

    public function add(Site $site): void;

    public function save(Site $site): void;

    public function delete(Site $site): void;

    public function findById(SiteId $id): ?Site;

    /**
     * Relit en verrouillant la ligne jusqu'à la fin de la transaction. À employer dès que le fichier
     * change ou disparaît : deux envois simultanés remplaceraient sinon le même, et l'un des deux
     * nouveaux resterait stocké sans que rien ne l'efface.
     */
    public function findByIdForUpdate(SiteId $id): ?Site;

    /**
     * Un autre site (que `$except`) porte-t-il déjà ce titre ou ce slug ?
     */
    public function isTitleOrSlugTaken(SiteTitle $title, Slug $slug, ?SiteId $except = null): bool;

    /**
     * Ajoute un clic à un site **publié**, en une seule requête atomique.
     *
     * @return bool `false` si aucun site publié ne porte cet identifiant
     */
    public function incrementClickCount(SiteId $id): bool;
}
