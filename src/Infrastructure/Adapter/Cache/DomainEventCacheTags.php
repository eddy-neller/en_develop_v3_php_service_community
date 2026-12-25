<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Cache;

use App\Domain\Contact\Event\ContactDomainEventInterface;
use App\Domain\ContactForm\Event\ContactFormDomainEventInterface;
use App\Domain\Forum\Event\ForumDomainEventInterface;
use App\Domain\Forum\Event\TopicViewedEvent;
use App\Domain\Gallery\Event\GalleryDomainEventInterface;
use App\Domain\Gallery\Event\ImageViewedEvent;
use App\Domain\Guestbook\Event\GuestbookDomainEventInterface;
use App\Domain\Jukebox\Event\JukeboxDomainEventInterface;
use App\Domain\Jukebox\Event\SongListenedEvent;
use App\Domain\Mailbox\Event\MailboxDomainEventInterface;
use App\Domain\Member\Event\MemberDomainEventInterface;
use App\Domain\News\Event\NewsDomainEventInterface;
use App\Domain\Partner\Event\PartnerDomainEventInterface;
use App\Domain\Portfolio\Event\PortfolioDomainEventInterface;
use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Domain\Survey\Event\SurveyDomainEventInterface;

/**
 * Source unique des tags de cache à purger pour un fait métier donné.
 *
 * Extraite du `CacheInvalidationMiddleware`, qui l'utilise seul : celui-ci orchestre (quand
 * purger), cette classe décide (quoi purger). C'est ici qu'un module supplémentaire viendrait
 * se brancher — et il devrait le faire **en même temps** qu'il rend une query cachable, jamais
 * après.
 *
 * Le typage porte sur le marqueur de module (`<Module>DomainEventInterface`), jamais sur les
 * événements un à un : sans lui, l'oubli d'un événement ne se verrait qu'à la lecture périmée.
 * Chaque module ajoute son bras au `match`.
 */
final readonly class DomainEventCacheTags
{
    /**
     * @return list<string> vide si l'événement n'affecte aucune query cachée
     */
    public function forEvent(DomainEventInterface $event): array
    {
        return match (true) {
            // Une vue de sujet ne change que son compteur : elle purge les sujets
            // (`DisplayTopicQuery::CACHE_TAG`), pas les catégories, qui n'affichent aucune vue.
            $event instanceof TopicViewedEvent => ['forum-topics'],
            // Tout autre fait du forum purge catégories et sujets (`DisplayCategoryQuery::CACHE_TAG`) :
            // un message change les totaux et le dernier message de sa catégorie et de sa racine.
            // Et les fiches des membres, qui affichent leur nombre de messages
            // (`DisplayMemberQuery::FORUM_POST_COUNT_CACHE_TAG`) : toutes, l'événement ne disant pas
            // quels auteurs il touche.
            $event instanceof ForumDomainEventInterface => ['forum', 'forum-topics', 'community-member-forum-posts'],
            // Une signature figure dans sa vue et dans toutes les pages de la liste : tout fait du
            // livre d'or purge le tag que portent les deux (`DisplaySignatureQuery::CACHE_TAG`).
            $event instanceof GuestbookDomainEventInterface => ['guestbook-signatures'],
            // Une vue d'image ne change que son compteur : elle purge les images
            // (`DisplayImageQuery::CACHE_TAG`), pas les catégories, que chaque vue viderait sinon.
            // Seule exception au typage par module, et elle ne fait que restreindre la purge.
            $event instanceof ImageViewedEvent => ['gallery-images'],
            // Tout autre fait de la galerie purge catégories et images
            // (`DisplayCategoryQuery::CACHE_TAG`) : une image déposée change le total de toute sa
            // branche, un déplacement le niveau de tous les descendants.
            $event instanceof GalleryDomainEventInterface => ['gallery', 'gallery-images'],
            // Le jukebox, pour les mêmes raisons : une écoute (`SongListenedEvent`) ne purge que les
            // morceaux (`DisplaySongQuery::CACHE_TAG`).
            $event instanceof SongListenedEvent => ['jukebox-songs'],
            $event instanceof JukeboxDomainEventInterface => ['jukebox', 'jukebox-songs'],
            // Même raisonnement pour un site : sa fiche et toutes les pages de la liste
            // (`DisplaySiteQuery::CACHE_TAG`). Un clic compris (`SiteClickedEvent`) : le nouveau
            // compte se voit dès la relecture.
            $event instanceof PortfolioDomainEventInterface => ['portfolio-sites'],
            // Un partenaire : sa fiche et toutes les listes, celles des propriétaires comprises
            // (`DisplayPartnerQuery::CACHE_TAG`). Un clic compris (`PartnerClickedEvent`) : le
            // nouveau compte se voit dès la relecture, et la liste est triée par clics.
            $event instanceof PartnerDomainEventInterface => ['partners'],
            // Les actualités sous un seul tag (`DisplayArticleQuery::CACHE_TAG`) : un commentaire
            // change le compteur de son article dans toutes les listes.
            $event instanceof NewsDomainEventInterface => ['news'],
            // Un fait sur un membre purge sa fiche (`DisplayMemberQuery::cacheTagFor()`), pas celle
            // des autres, et toutes les pages de la liste des membres (`DisplayListMemberQuery`) :
            // un renommage déplace un membre, une suppression le retire. Et les actualités, qui affichent son pseudo et son profil sous ce qu'il a
            // écrit (`NewsAuthorDirectoryInterface`), et le forum, pour la même raison
            // (`ForumAuthorDirectoryInterface`) : un membre renommé l'est partout aussitôt. Et les
            // partenaires, que l'administrateur cherche par le pseudo de leur propriétaire.
            $event instanceof MemberDomainEventInterface => ['community-member-' . $event->getUserAccountId()->toString(), 'community-members', 'news', 'forum', 'forum-topics', 'partners'],
            // Les sondages ne sont pas en cache : leurs lectures portent les votes, qu'un votant doit
            // voir aussitôt (`DisplayQuestionQuery`). Rien à purger, et c'est voulu.
            $event instanceof SurveyDomainEventInterface => [],
            // Le carnet de contacts n'est pas en cache : chaque lecture n'est faite que pour un membre,
            // qui doit voir aussitôt la réponse donnée ou reçue (`DisplayContactQuery`). Rien à purger.
            $event instanceof ContactDomainEventInterface => [],
            // La messagerie non plus, pour la même raison : une boîte n'est lue que par son membre,
            // qui doit voir aussitôt le message arrivé (`DisplayListReceivedMessageQuery`).
            $event instanceof MailboxDomainEventInterface => [],
            // Le formulaire de contact n'a aucune lecture : son message n'est pas conservé.
            $event instanceof ContactFormDomainEventInterface => [],
            default => [],
        };
    }
}
