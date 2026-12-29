<?php

declare(strict_types=1);

namespace App\Application\Member\UseCase\Query\DisplayMember;

use App\Application\Shared\CQRS\Query\CacheableQueryInterface;

final readonly class DisplayMemberQuery implements CacheableQueryInterface
{
    /**
     * Les fiches et les pages de la liste portent toutes le nombre de messages du forum de leurs
     * membres : un fait du forum les purge toutes, faute de savoir quels auteurs il touche (un sujet
     * supprimé décompte chacun de ses répondants). Recopié dans `DomainEventCacheTags`, comme le
     * préfixe ci-dessous.
     */
    public const string FORUM_POST_COUNT_CACHE_TAG = 'community-member-forum-posts';

    private const string CACHE_TAG_PREFIX = 'community-member-';

    private const int CACHE_TTL_SECONDS = 3600;

    public string $userAccountId;

    /**
     * L'URL accepte l'identifiant en majuscules, mais un fait purge le tag en minuscules, la forme de
     * `UserAccountId` : la fiche lue en majuscules resterait en cache une heure après une
     * modification, ou une suppression.
     */
    public function __construct(string $userAccountId)
    {
        $this->userAccountId = strtolower($userAccountId);
    }

    /**
     * Un tag par membre : un fait sur l'un ne purge pas la fiche des autres. Le préfixe est
     * recopié dans `DomainEventCacheTags`, que la règle de dépendance tient à l'écart des use
     * cases : `DomainEventCacheTagsTest` vérifie que les deux s'accordent.
     */
    public static function cacheTagFor(string $userAccountId): string
    {
        return self::CACHE_TAG_PREFIX . $userAccountId;
    }

    public function cacheKey(): string
    {
        return 'community-member-item-' . $this->userAccountId;
    }

    public function cacheTtl(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function cacheTags(): array
    {
        return [self::cacheTagFor($this->userAccountId), self::FORUM_POST_COUNT_CACHE_TAG];
    }
}
