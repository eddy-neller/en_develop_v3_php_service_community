<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Cache;

use App\Domain\Gallery\Event\GalleryDomainEventInterface;
use App\Domain\Guestbook\Event\GuestbookDomainEventInterface;
use App\Domain\Jukebox\Event\JukeboxDomainEventInterface;
use App\Domain\Member\Event\MemberDomainEventInterface;
use App\Domain\Partner\Event\PartnerDomainEventInterface;
use App\Domain\Portfolio\Event\PortfolioDomainEventInterface;
use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Domain\Survey\Event\SurveyDomainEventInterface;

/**
 * Source unique des tags de cache à purger pour un fait métier donné.
 *
 * Extraite du `CacheInvalidationMiddleware`, qui l'utilise seul : celui-ci orchestre (quand
 * purger), cette classe décide (quoi purger). C'est ici qu'un contexte supplémentaire viendrait
 * se brancher — et il devrait le faire **en même temps** qu'il rend une query cachable, jamais
 * après.
 *
 * Le typage porte sur le marqueur de contexte (`<Contexte>DomainEventInterface`), jamais sur les
 * événements un à un : sans lui, l'oubli d'un événement ne se verrait qu'à la lecture périmée.
 * Chaque bounded context ajoute son bras au `match`.
 */
final readonly class DomainEventCacheTags
{
    /**
     * @return list<string> vide si l'événement n'affecte aucune query cachée
     */
    public function forEvent(DomainEventInterface $event): array
    {
        return match (true) {
            // Une signature figure dans sa vue et dans toutes les pages de la liste : tout fait du
            // livre d'or purge le tag que portent les deux (`DisplaySignatureQuery::CACHE_TAG`).
            $event instanceof GuestbookDomainEventInterface => ['guestbook-signatures'],
            // Toute la galerie sous un seul tag (`DisplayCategoryQuery::CACHE_TAG`) : une image déposée
            // change le total de toute sa branche, un déplacement le niveau de tous les descendants.
            // Une vue d'image comprise (`ImageViewedEvent`) : chaque vue vide donc tout ce cache.
            $event instanceof GalleryDomainEventInterface => ['gallery'],
            // Le jukebox, pour la même raison (`Jukebox\…\DisplayCategoryQuery::CACHE_TAG`). Une écoute
            // comprise (`SongListenedEvent`) : chaque écoute vide donc tout ce cache.
            $event instanceof JukeboxDomainEventInterface => ['jukebox'],
            // Même raisonnement pour un site : sa fiche et toutes les pages de la liste
            // (`DisplaySiteQuery::CACHE_TAG`). Un clic compris (`SiteClickedEvent`) : le nouveau
            // compte se voit dès la relecture.
            $event instanceof PortfolioDomainEventInterface => ['portfolio-sites'],
            // Un partenaire : sa fiche et toutes les listes, celles des propriétaires comprises
            // (`DisplayPartnerQuery::CACHE_TAG`). Un clic compris (`PartnerClickedEvent`) : le
            // nouveau compte se voit dès la relecture, et la liste est triée par clics.
            $event instanceof PartnerDomainEventInterface => ['partners'],
            // Un fait sur un membre ne purge que sa fiche (`DisplayMemberQuery::cacheTagFor()`),
            // pas celle des autres.
            $event instanceof MemberDomainEventInterface => ['community-member-' . $event->getUserAccountId()->toString()],
            // Les sondages ne sont pas en cache : leurs lectures portent les votes, qu'un votant doit
            // voir aussitôt (`DisplayQuestionQuery`). Rien à purger, et c'est voulu.
            $event instanceof SurveyDomainEventInterface => [],
            default => [],
        };
    }
}
